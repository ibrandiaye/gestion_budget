<?php

namespace App\Http\Controllers;

use App\Models\Engagement;
use App\Models\Mandat;
use App\Models\Compte;
use App\Models\Budget;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EngagementController extends Controller
{
    public function index()
    {
        $query = Engagement::with(['commande.compte', 'commande.service', 'compte', 'service'])
            ->orderByDesc('created_at');

        if (Auth::user()->role === 'service') {
            $query->where(function ($q) {
                $q->whereHas('commande', function ($q2) {
                    $q2->where('service_id', Auth::user()->service_id);
                })->orWhere('service_id', Auth::user()->service_id);
            });
        }

        $engagements = $query->paginate(20);

        return view('engagements.index', compact('engagements'));
    }

    public function createDirect()
    {
        $comptes = Compte::where('etat', 'actif')
            ->whereNotNull('compte_parent_id')
            ->where(function($q) {
                $q->where('is_marche', false)->orWhereNull('is_marche');
            })
            ->orderBy('numero')
            ->get();
        
        $budget = Budget::whereIn('statut', ['brouillon', 'actif'])->latest('annee')->first();
        
        // Only admin can create direct engagements or maybe service too? 
        // We'll pass the current user's service logic in the view
        $services = Service::all();

        return view('engagements.create_direct', compact('comptes', 'budget', 'services'));
    }

    public function storeDirect(Request $request)
    {
        $request->validate([
            'compte_id' => 'required|exists:comptes,id',
            'date' => 'required|date',
            'objet' => 'required|string|max:191',
            'montant' => 'required|numeric|min:1',
            'nom_fournisseur' => 'nullable|string|max:191',
        ]);

        $compte = Compte::findOrFail($request->compte_id);
        if ($compte->is_marche) {
            return back()->withErrors([
                'compte_id' => "Les lignes budgétaires à marché ne peuvent pas être utilisées pour un engagement direct. Veuillez sélectionner une ligne budgétaire à engagement direct."
            ])->withInput();
        }

        $budget = Budget::whereIn('statut', ['brouillon', 'actif'])->latest('annee')->first();
        if (!$budget) {
            return back()->withErrors(['budget' => 'Aucun budget actif trouvé.']);
        }

        $service_id = Auth::user()->role === 'admin' && $request->filled('service_id') 
            ? $request->service_id 
            : Auth::user()->service_id;

        $situation = Engagement::calculerSituationBudgetaire($budget->id, $compte->id, (float) $request->montant);
        $dotation = $situation['credits_ouverts'] + $situation['modifications_credits'];
        $disponible = $situation['disponible_avant'];

        if ($request->montant > $disponible) {
            return back()->withErrors([
                'budget' => "Budget insuffisant sur le compte " . $compte->numero . ". Dotation: " . number_format($dotation, 0, ',', ' ') . " FCFA. Disponible: " . number_format($disponible, 0, ',', ' ') . " FCFA. Demandé: " . number_format($request->montant, 0, ',', ' ') . " FCFA."
            ])->withInput();
        }

        Engagement::create(array_merge([
            'numero' => Engagement::generateNumero(),
            'commande_id' => null,
            'compte_id' => $request->compte_id,
            'service_id' => $service_id,
            'budget_id' => $budget->id,
            'date' => $request->date,
            'objet' => $request->objet,
            'nature' => 'Engagement direct',
            'montant' => $request->montant,
            'nom_fournisseur' => $request->nom_fournisseur,
            'statut' => 'cree',
        ], $situation));

        return redirect()->route('engagements.index')->with('success', 'Engagement direct créé avec succès.');
    }

    public function show(Engagement $engagement)
    {
        $engagement->load(['compte', 'service', 'commande.compte', 'commande.service', 'commande.articlesValides', 'mandat']);
        $budgetId = $engagement->budget_id ?? $engagement->commande?->budget_id;
        $compteId = $engagement->compte_id ?? $engagement->commande?->compte_id;
        $dotation = ((float) $engagement->credits_ouverts + (float) $engagement->modifications_credits);
        if ($dotation == 0 && $budgetId && $compteId) {
            $situation = Engagement::calculerSituationBudgetaire($budgetId, $compteId, (float) $engagement->montant, $engagement->id);
            $dotation = $situation['credits_ouverts'] + $situation['modifications_credits'];
        }
        return view('engagements.show', compact('engagement', 'dotation'));
    }

    public function valider(Engagement $engagement)
    {
        if ($engagement->statut !== 'cree') {
            return back()->withErrors(['statut' => 'Cet engagement ne peut pas être validé.']);
        }

        $engagement->update([
            'statut' => 'valide',
            'valide_par' => Auth::id(),
            'valide_at' => now(),
        ]);

        // Create mandat
        $compte = $engagement->compte ?? ($engagement->commande ? $engagement->commande->compte : null);
        $fournisseur = $engagement->commande?->marche?->fournisseur;
        if (!$fournisseur && $engagement->nom_fournisseur) {
            $fournisseur = \App\Models\Fournisseur::where('nom', $engagement->nom_fournisseur)->first();
        }
        $montantLettres = \App\Helpers\NumberToWords::convert($engagement->montant) . ' francs CFA';
        
        Mandat::create([
            'numero' => Mandat::generateNumero(),
            'engagement_id' => $engagement->id,
            'date' => now()->toDateString(),
            'objet_depense' => $engagement->objet,
            'montant' => $engagement->montant,
            'montant_lettres' => $montantLettres,
            'beneficiaire' => $engagement->nom_fournisseur ?? 'Non spécifié',
            'compte_principal' => $compte ? substr($compte->numero, 0, 2) : '',
            'compte_imputation' => $compte->numero ?? '',
            'libelle_imputation' => $compte->libelle ?? '',
            'mode_reglement' => ($fournisseur && ($fournisseur->banque || $fournisseur->numero_compte)) ? 'Virement bancaire' : null,
            'etablissement' => $fournisseur?->banque,
            'numero_compte' => $fournisseur?->numero_compte,
            'statut' => 'cree',
        ]);

        return redirect()->route('mandats.index')->with('success', 'Engagement validé et mandat créé.');
    }

    public function rejeter(Request $request, Engagement $engagement)
    {
        if ($engagement->statut !== 'cree') {
            return back()->withErrors(['statut' => 'Cet engagement ne peut pas être rejeté.']);
        }

        $request->validate([
            'motif' => 'required|string|max:1000',
        ]);

        $engagement->update([
            'statut' => 'rejete',
            'valide_par' => Auth::id(),
            'valide_at' => now(),
            'motif_rejet' => $request->motif,
        ]);

        return back()->with('success', 'Engagement rejeté.');
    }

    public function document(Engagement $engagement)
    {
        $engagement->load(['budget', 'compte', 'service', 'commande.compte', 'commande.service', 'commande.articlesValides']);

        $budgetId = $engagement->budget_id ?? $engagement->commande?->budget_id;
        $compteId = $engagement->compte_id ?? $engagement->commande?->compte_id;

        if (
            (float) $engagement->credits_ouverts == 0 &&
            (float) $engagement->disponible_avant == 0 &&
            (float) $engagement->nouveau_disponible == 0 &&
            $budgetId &&
            $compteId
        ) {
            $situation = Engagement::calculerSituationBudgetaire($budgetId, $compteId, (float) $engagement->montant, $engagement->id);
            $engagement->credits_ouverts = $situation['credits_ouverts'];
            $engagement->modifications_credits = $situation['modifications_credits'];
            $engagement->engagements_anterieurs = $situation['engagements_anterieurs'];
            $engagement->disponible_avant = $situation['disponible_avant'];
            $engagement->depenses_jour = $situation['depenses_jour'];
            $engagement->nouveau_disponible = $situation['nouveau_disponible'];
        }

        $dotation = (float) $engagement->credits_ouverts + (float) $engagement->modifications_credits;

        return view('engagements.document', compact('engagement', 'dotation'));
    }
}
