<?php

namespace App\Http\Controllers;

use App\Models\Commande;
use App\Models\CommandeArticle;
use App\Models\Compte;
use App\Models\Budget;
use App\Models\Engagement;
use App\Models\LigneBudget;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CommandeController extends Controller
{
    public function index()
    {
        $query = Commande::with(['compte', 'service', 'articles'])
            ->orderByDesc('created_at');

        if (Auth::user()->role === 'service') {
            $query->where('service_id', Auth::user()->service_id);
        }

        $commandes = $query->paginate(20);

        return view('commandes.index', compact('commandes'));
    }

    public function create()
    {
        $comptes = Compte::with(['articles' => fn($q) => $q->where('actif', true)])
            ->where('etat', 'actif')
            ->whereNotNull('compte_parent_id')
            ->get();
        
        $budget = Budget::whereIn('statut', ['brouillon', 'actif'])->latest('annee')->first();
        $marches = \App\Models\Marche::with(['fournisseur', 'articles'])->get();

        return view('commandes.create', compact('comptes', 'budget', 'marches'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'compte_id' => 'required|exists:comptes,id',
            'date' => 'required|date',
            'fournisseur' => 'nullable|string|max:191',
            'reference' => 'nullable|string|max:191',
            'caisse' => 'nullable|string|max:100',
            'fichier' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120', // Max 5MB
            'source' => 'required|string|in:Marché,Facture Pro-forma,Autre',
            'marche_id' => 'nullable|exists:marches,id|required_if:source,Marché',
            'appliquer_tva' => 'nullable',
            'articles' => 'required_unless:source,Marché|array',
            'articles.*.article_id' => 'required_with:articles|exists:articles,id',
            'articles.*.conditionnement' => 'nullable|string|max:100',
            'articles.*.quantite' => 'required_with:articles|integer|min:1',
            'articles.*.prix_unitaire' => 'required_with:articles|numeric|min:0',
        ]);

        $budget = Budget::whereIn('statut', ['brouillon', 'actif'])->latest('annee')->first();

        if (!$budget) {
            return back()->withErrors(['budget' => 'Aucun exercice budgétaire actif.']);
        }

        // Resolve articles and TVA if source is Marché vs Hors Marché
        $articlesSource = $request->articles;
        $fournisseurNom = $request->fournisseur;
        $appliquerTva = false;
        
        if ($request->source === 'Marché') {
            $marche = \App\Models\Marche::with(['articles', 'fournisseur'])->find($request->marche_id);
            if ($marche && $marche->fournisseur) {
                $fournisseurNom = $marche->fournisseur->nom;
            }
            $appliquerTva = $marche ? ((bool) $marche->appliquer_tva || $marche->montant_tva > 0) : false;
            $articlesSource = $marche->articles->map(function($art) {
                return [
                    'designation' => $art->designation,
                    'conditionnement' => $art->conditionnement,
                    'quantite' => $art->quantite,
                    'prix_unitaire' => $art->prix_unitaire,
                ];
            })->toArray();
        } else {
            $appliquerTva = $request->boolean('appliquer_tva');
        }

        // Calculate total amount HT, TVA (18%), and TTC
        $montantHt = 0;
        foreach ($articlesSource as $art) {
            $montantHt += $art['quantite'] * $art['prix_unitaire'];
        }
        $montantTva = $appliquerTva ? round($montantHt * 0.18, 2) : 0;
        $montantTotal = $montantHt + $montantTva;

        // --- DEBUT MODIFICATION : Contrôle Budget Global Compte ---
        $compte = Compte::findOrFail($request->compte_id);
        $dotation = $compte->getDotationForBudget($budget->id);
        
        // Calculer le total déjà commandé sur ce compte pour ce budget (tous services confondus)
        $totalCommandeCompte = Commande::where('budget_id', $budget->id)
            ->where('compte_id', $request->compte_id)
            ->sum('montant_ttc');
        
        $disponible = $dotation - $totalCommandeCompte;

        if ($montantTotal > $disponible) {
            return back()->withErrors([
                'budget' => "Budget insuffisant sur le compte " . $compte->numero . ". Dotation: " . number_format($dotation, 0, ',', ' ') . " FCFA. Disponible pour commande: " . number_format($disponible, 0, ',', ' ') . " FCFA. Demandé: " . number_format($montantTotal, 0, ',', ' ') . " FCFA."
            ]);
        }
        // --- FIN MODIFICATION ---

        $fichierPath = null;
        if ($request->hasFile('fichier')) {
            $fichierPath = $request->file('fichier')->store('commandes', 'public');
        }

        DB::transaction(function () use ($request, $budget, $montantTva, $montantTotal, $fichierPath, $fournisseurNom, $articlesSource) {
            $commande = Commande::create([
                'numero' => Commande::generateNumero(),
                'date' => $request->date,
                'compte_id' => $request->compte_id,
                'service_id' => Auth::user()->service_id,
                'budget_id' => $budget->id,
                'fournisseur' => $fournisseurNom,
                'reference' => $request->reference,
                'source' => $request->source,
                'marche_id' => $request->source === 'Marché' ? $request->marche_id : null,
                'caisse' => $request->caisse ?? 'Caisse avance',
                'fichier' => $fichierPath ?? null,
                'montant_tva' => $montantTva,
                'montant_ttc' => $montantTotal,
                'statut' => 'brouillon',
            ]);

            foreach ($articlesSource as $art) {
                $designation = $art['designation'] ?? '';
                if (empty($designation) && !empty($art['article_id'])) {
                    $articleModel = \App\Models\Article::find($art['article_id']);
                    if ($articleModel) {
                        $designation = $articleModel->designation;
                    }
                }

                CommandeArticle::create([
                    'commande_id' => $commande->id,
                    'article_id' => $art['article_id'] ?? null,
                    'designation' => $designation,
                    'conditionnement' => $art['conditionnement'] ?? null,
                    'quantite' => $art['quantite'],
                    'prix_unitaire' => $art['prix_unitaire'],
                    'montant_ht' => $art['quantite'] * $art['prix_unitaire'],
                    'valide' => false,
                ]);
            }
        });

        return redirect()->route('commandes.index')->with('success', 'Bon de commande créé avec succès.');
    }

    public function edit(Commande $commande)
    {
        if (!in_array($commande->statut, ['brouillon', 'rejete'])) {
            return back()->withErrors(['statut' => 'Seule une commande en brouillon peut être modifiée.']);
        }

        $comptes = Compte::with(['articles' => fn($q) => $q->where('actif', true)])
            ->where('etat', 'actif')
            ->whereNotNull('compte_parent_id')
            ->get();
            
        $budget = Budget::whereIn('statut', ['brouillon', 'actif'])->latest('annee')->first();
        $marches = \App\Models\Marche::with(['fournisseur', 'articles'])->get();

        $commande->load('articles');

        return view('commandes.edit', compact('commande', 'comptes', 'budget', 'marches'));
    }

    public function update(Request $request, Commande $commande)
    {
        if (!in_array($commande->statut, ['brouillon', 'rejete'])) {
            return back()->withErrors(['statut' => 'Seule une commande en brouillon peut être modifiée.']);
        }

        $request->validate([
            'compte_id' => 'required|exists:comptes,id',
            'date' => 'required|date',
            'fournisseur' => 'nullable|string|max:191',
            'reference' => 'nullable|string|max:191',
            'caisse' => 'nullable|string|max:100',
            'fichier' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
            'source' => 'required|string|in:Marché,Facture Pro-forma,Autre',
            'marche_id' => 'nullable|exists:marches,id|required_if:source,Marché',
            'appliquer_tva' => 'nullable',
            'articles' => 'required_unless:source,Marché|array',
            'articles.*.article_id' => 'required_with:articles|exists:articles,id',
            'articles.*.conditionnement' => 'nullable|string|max:100',
            'articles.*.quantite' => 'required_with:articles|integer|min:1',
            'articles.*.prix_unitaire' => 'required_with:articles|numeric|min:0',
        ]);

        $budget = Budget::whereIn('statut', ['brouillon', 'actif'])->latest('annee')->first();
        if (!$budget) {
            return back()->withErrors(['budget' => 'Aucun exercice budgétaire actif.']);
        }

        $articlesSource = $request->articles ?? [];
        $fournisseurNom = $request->fournisseur;
        $appliquerTva = false;
        
        if ($request->source === 'Marché') {
            $marche = \App\Models\Marche::with(['articles', 'fournisseur'])->find($request->marche_id);
            if ($marche && $marche->fournisseur) {
                $fournisseurNom = $marche->fournisseur->nom;
            }
            $appliquerTva = $marche ? ((bool) $marche->appliquer_tva || $marche->montant_tva > 0) : false;
            $articlesSource = $marche->articles->map(function($art) {
                return [
                    'designation' => $art->designation,
                    'conditionnement' => $art->conditionnement,
                    'quantite' => $art->quantite,
                    'prix_unitaire' => $art->prix_unitaire,
                    'article_id' => null
                ];
            })->toArray();
        } else {
            $appliquerTva = $request->boolean('appliquer_tva');
        }

        $montantHt = 0;
        foreach ($articlesSource as $art) {
            $montantHt += $art['quantite'] * $art['prix_unitaire'];
        }
        $montantTva = $appliquerTva ? round($montantHt * 0.18, 2) : 0;
        $montantTotal = $montantHt + $montantTva;

        $compte = Compte::findOrFail($request->compte_id);
        $dotation = $compte->getDotationForBudget($budget->id);
        
        $totalCommandeCompte = Commande::where('budget_id', $budget->id)
            ->where('compte_id', $request->compte_id)
            ->where('id', '!=', $commande->id)
            ->sum('montant_ttc');
        
        $disponible = $dotation - $totalCommandeCompte;

        if ($montantTotal > $disponible) {
            return back()->withErrors([
                'budget' => "Budget insuffisant sur le compte " . $compte->numero . ". Dotation: " . number_format($dotation, 0, ',', ' ') . " FCFA. Disponible pour commande: " . number_format($disponible, 0, ',', ' ') . " FCFA. Demandé: " . number_format($montantTotal, 0, ',', ' ') . " FCFA."
            ]);
        }

        $fichierPath = $commande->fichier;
        if ($request->hasFile('fichier')) {
            $fichierPath = $request->file('fichier')->store('commandes', 'public');
        }

        DB::transaction(function () use ($commande, $request, $montantTva, $montantTotal, $fichierPath, $fournisseurNom, $articlesSource) {
            $commande->update([
                'date' => $request->date,
                'compte_id' => $request->compte_id,
                'fournisseur' => $fournisseurNom,
                'reference' => $request->reference,
                'source' => $request->source,
                'marche_id' => $request->source === 'Marché' ? $request->marche_id : null,
                'caisse' => $request->caisse ?? 'Caisse avance',
                'fichier' => $fichierPath,
                'montant_tva' => $montantTva,
                'montant_ttc' => $montantTotal,
            ]);

            $commande->articles()->delete();

            foreach ($articlesSource as $art) {
                $designation = $art['designation'] ?? '';
                if (empty($designation) && !empty($art['article_id'])) {
                    $articleModel = \App\Models\Article::find($art['article_id']);
                    if ($articleModel) {
                        $designation = $articleModel->designation;
                    }
                }

                CommandeArticle::create([
                    'commande_id' => $commande->id,
                    'article_id' => $art['article_id'] ?? null,
                    'designation' => $designation,
                    'conditionnement' => $art['conditionnement'] ?? null,
                    'quantite' => $art['quantite'],
                    'prix_unitaire' => $art['prix_unitaire'],
                    'montant_ht' => $art['quantite'] * $art['prix_unitaire'],
                    'valide' => false,
                ]);
            }
        });

        return redirect()->route('commandes.show', $commande)->with('success', 'Bon de commande modifié avec succès.');
    }

    public function destroy(Commande $commande)
    {
        if (!in_array($commande->statut, ['brouillon', 'rejete'])) {
            return back()->withErrors(['statut' => 'Seule une commande en brouillon peut être supprimée.']);
        }
        
        DB::transaction(function () use ($commande) {
            $commande->articles()->delete();
            $commande->delete();
        });

        return redirect()->route('commandes.index')->with('success', 'Commande supprimée avec succès.');
    }

    public function show(Commande $commande)
    {
        $commande->load(['compte', 'service', 'articles', 'engagement.mandat', 'pvReceptions', 'marche']);
        return view('commandes.show', compact('commande'));
    }

    public function soumettre(Commande $commande)
    {
        if ($commande->statut !== 'brouillon') {
            return back()->withErrors(['statut' => 'Cette commande ne peut pas être soumise.']);
        }

        $commande->update(['statut' => 'soumis']);

        return back()->with('success', 'Bon de commande soumis pour validation.');
    }

    public function validerArticle(Request $request, Commande $commande, CommandeArticle $article)
    {
        if ($commande->statut !== 'soumis') {
            return back()->withErrors(['statut' => 'La commande doit être soumise pour valider les articles.']);
        }

        if ($article->commande_id !== $commande->id) {
            return back()->withErrors(['article' => 'Cet article n\'appartient pas à cette commande.']);
        }

        $article->update(['valide' => true]);

        return back()->with('success', 'Article validé.');
    }

    public function validerTousArticles(Commande $commande)
    {
        if ($commande->statut !== 'soumis') {
            return back()->withErrors(['statut' => 'La commande doit être soumise pour valider les articles.']);
        }

        $commande->articles()->update(['valide' => true]);

        return back()->with('success', 'Toutes les lignes de commande ont été validées.');
    }

    public function updateArticle(Request $request, Commande $commande, CommandeArticle $article)
    {
        if ($commande->statut !== 'soumis') {
            return back()->withErrors(['statut' => 'La commande doit être soumise pour modifier une ligne lors de la validation.']);
        }

        if ($article->commande_id !== $commande->id) {
            return back()->withErrors(['article' => 'Cet article n\'appartient pas à cette commande.']);
        }

        $validated = $request->validate([
            'designation' => 'required|string|max:255',
            'conditionnement' => 'nullable|string|max:100',
            'quantite' => 'required|numeric|min:1',
            'prix_unitaire' => 'required|numeric|min:0',
        ]);

        DB::transaction(function () use ($commande, $article, $validated) {
            $montantHt = $validated['quantite'] * $validated['prix_unitaire'];

            $article->update([
                'designation' => $validated['designation'],
                'conditionnement' => $validated['conditionnement'] ?? null,
                'quantite' => $validated['quantite'],
                'prix_unitaire' => $validated['prix_unitaire'],
                'montant_ht' => $montantHt,
            ]);

            $totalHt = $commande->articles()->sum('montant_ht');
            $hasTva = $commande->montant_tva > 0;
            $montantTva = $hasTva ? round($totalHt * 0.18, 2) : 0;

            $commande->update([
                'montant_tva' => $montantTva,
                'montant_ttc' => $totalHt + $montantTva,
            ]);
        });

        return back()->with('success', 'Ligne de commande modifiée avec succès.');
    }

    public function rejeterArticle(Request $request, Commande $commande, CommandeArticle $article)
    {
        if ($commande->statut !== 'soumis') {
            return back()->withErrors(['statut' => 'La commande doit être soumise pour rejeter les articles.']);
        }

        $article->update(['valide' => false]);

        return back()->with('success', 'Article rejeté.');
    }

    public function refuser(Request $request, Commande $commande)
    {
        if ($commande->statut !== 'soumis') {
            return back()->withErrors(['statut' => 'Cette commande ne peut pas être refusée.']);
        }

        $request->validate([
            'motif' => 'required|string|max:1000',
        ]);

        $commande->update([
            'statut' => 'brouillon',
            'valide_par' => Auth::id(),
            'valide_at' => now(),
            'motif_rejet' => $request->motif,
        ]);

        return back()->with('success', 'Commande renvoyée en brouillon avec succès.');
    }

    public function finaliserValidation(Commande $commande)
    {
        if ($commande->statut !== 'soumis') {
            return back()->withErrors(['statut' => 'La commande doit être soumise.']);
        }

        $articlesValides = $commande->articlesValides()->count();

        if ($articlesValides === 0) {
            $commande->update([
                'statut' => 'brouillon',
                'valide_par' => Auth::id(),
                'valide_at' => now(),
            ]);
            return back()->with('success', 'Commande renvoyée en brouillon (aucun article validé).');
        }

        // Calculate validated HT and apply 18% TVA if TVA was enabled on this commande
        $montantHtValide = $commande->articlesValides()->sum('montant_ht');
        $hasTva = $commande->montant_tva > 0;
        $montantTvaValide = $hasTva ? round($montantHtValide * 0.18, 2) : 0;
        $montantValide = $montantHtValide + $montantTvaValide;

        $commande->update([
            'statut' => 'valide',
            'valide_par' => Auth::id(),
            'valide_at' => now(),
            'montant_tva' => $montantTvaValide,
            'montant_ttc' => $montantValide,
        ]);

        // Create engagement with validated amount (including TVA if applicable)
        $situation = Engagement::calculerSituationBudgetaire(
            $commande->budget_id,
            $commande->compte_id,
            (float) $montantValide
        );

        Engagement::create(array_merge([
            'numero' => Engagement::generateNumero(),
            'commande_id' => $commande->id,
            'compte_id' => $commande->compte_id,
            'service_id' => $commande->service_id,
            'budget_id' => $commande->budget_id,
            'date' => now()->toDateString(),
            'objet' => $commande->articles->first()->designation ?? 'Commande ' . $commande->numero,
            'nature' => $commande->compte->compteParent->type ?? 'Fonctionnement',
            'montant' => $montantValide,
            'nom_fournisseur' => $commande->fournisseur ?? 'Non spécifié',
            'statut' => 'cree',
        ], $situation));

        return redirect()->route('engagements.index')->with('success', 'Commande validée et engagement créé.');
    }

    public function document(Commande $commande)
    {
        $commande->load(['compte', 'service', 'articles']);
        
        // Get budget line for this compte and service
        $ligneBudget = LigneBudget::where('budget_id', $commande->budget_id)
            ->where('compte_id', $commande->compte_id)
            ->where('service_id', $commande->service_id)
            ->first();
        
        $dotation = 0;
        if ($commande->compte) {
            $dotationInitiale = (float) ($commande->compte->getDotationForBudget($commande->budget_id) ?: $commande->compte->lignesBudget()->where('budget_id', $commande->budget_id)->sum('montant_alloue'));
            $virementsRecus = (float) \App\Models\Ajustement::where('budget_id', $commande->budget_id)
                ->whereHas('destLigne', fn($q) => $q->where('compte_id', $commande->compte_id))
                ->sum('montant');
            $virementsEmis = (float) \App\Models\Ajustement::where('budget_id', $commande->budget_id)
                ->whereHas('sourceLigne', fn($q) => $q->where('compte_id', $commande->compte_id))
                ->sum('montant');
            $dotation = $dotationInitiale + $virementsRecus - $virementsEmis;
        }
        $creditsEngages = (float) Engagement::where('budget_id', $commande->budget_id)->where('compte_id', $commande->compte_id)->where('statut', '!=', 'rejete')->sum('montant');
        $disponible = $dotation - $creditsEngages;
        
        // Montant total et articles
        if ($commande->statut === 'valide') {
            $articles = $commande->articles->where('valide', true);
        } else {
            $articles = $commande->articles;
        }

        $montantHt = $articles->sum('montant_ht');
        $montantTva = ($commande->montant_tva > 0) ? round($montantHt * 0.18, 2) : 0;
        $montantTotal = $montantHt + $montantTva;
        $montantEnLettres = \App\Helpers\NumberToWords::convert($montantTotal);
        
        return view('commandes.document', compact('commande', 'dotation', 'creditsEngages', 'disponible', 'montantEnLettres', 'articles', 'montantHt', 'montantTva', 'montantTotal'));
    }
}
