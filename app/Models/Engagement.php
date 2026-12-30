<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Engagement extends Model
{
    use HasFactory;

    protected $fillable = [
        'numero',
        'commande_id',
        'compte_id',
        'service_id',
        'budget_id',
        'date',
        'objet',
        'nature',
        'montant',
        'nom_fournisseur',
        'sonafel',
        'credits_ouverts',
        'modifications_credits',
        'engagements_anterieurs',
        'disponible_avant',
        'depenses_jour',
        'nouveau_disponible',
        'statut',
        'valide_par',
        'valide_at',
        'motif_rejet',
    ];

    protected $casts = [
        'date' => 'date',
        'valide_at' => 'datetime',
        'montant' => 'decimal:2',
        'credits_ouverts' => 'decimal:2',
        'modifications_credits' => 'decimal:2',
        'engagements_anterieurs' => 'decimal:2',
        'disponible_avant' => 'decimal:2',
        'depenses_jour' => 'decimal:2',
        'nouveau_disponible' => 'decimal:2',
    ];

    /**
     * Generate unique engagement number
     */
    public static function generateNumero()
    {
        $year = date('y');
        $prefix = 'BE' . $year . '-';
        $last = self::where('numero', 'like', $prefix . '%')
            ->orderByDesc('numero')
            ->first();

        if ($last) {
            $lastNum = intval(substr($last->numero, -4));
            $newNum = str_pad($lastNum + 1, 4, '0', STR_PAD_LEFT);
        } else {
            $newNum = '0001';
        }

        return $prefix . $newNum;
    }

    public function commande()
    {
        return $this->belongsTo(Commande::class);
    }

    public function validePar()
    {
        return $this->belongsTo(User::class, 'valide_par');
    }

    public function mandat()
    {
        return $this->hasOne(Mandat::class);
    }

    public function compte()
    {
        return $this->belongsTo(Compte::class);
    }

    public function service()
    {
        return $this->belongsTo(Service::class);
    }

    public function budget()
    {
        return $this->belongsTo(Budget::class);
    }

    /**
     * Calcule la situation budgétaire d'un compte pour un exercice donné
     * au moment d'un engagement.
     */
    public static function calculerSituationBudgetaire(?int $budgetId, ?int $compteId, float $montant, ?int $engagementId = null): array
    {
        if (!$budgetId || !$compteId) {
            return [
                'credits_ouverts' => 0,
                'modifications_credits' => 0,
                'engagements_anterieurs' => 0,
                'disponible_avant' => 0,
                'depenses_jour' => $montant,
                'nouveau_disponible' => -$montant,
            ];
        }

        $compte = Compte::find($compteId);
        $creditsOuverts = $compte ? (float) $compte->getDotationForBudget($budgetId) : 0;

        $virementPlus = (float) Ajustement::where('budget_id', $budgetId)
            ->whereHas('destLigne', fn($q) => $q->where('compte_id', $compteId))
            ->sum('montant');
        $virementMoins = (float) Ajustement::where('budget_id', $budgetId)
            ->whereHas('sourceLigne', fn($q) => $q->where('compte_id', $compteId))
            ->sum('montant');
        $modificationsCredits = $virementPlus - $virementMoins;

        $query = self::where('statut', '!=', 'rejete')
            ->where(function ($q) use ($budgetId, $compteId) {
                $q->where(function ($sub) use ($budgetId, $compteId) {
                    $sub->where('budget_id', $budgetId)
                        ->where('compte_id', $compteId);
                })->orWhereHas('commande', function ($sub) use ($budgetId, $compteId) {
                    $sub->where('budget_id', $budgetId)
                        ->where('compte_id', $compteId);
                });
            });

        if ($engagementId !== null) {
            $query->where('id', '<', $engagementId);
        }

        $engagementsAnterieurs = (float) $query->sum('montant');
        $disponibleAvant = ($creditsOuverts + $modificationsCredits) - $engagementsAnterieurs;
        $nouveauDisponible = $disponibleAvant - $montant;

        return [
            'credits_ouverts' => $creditsOuverts,
            'modifications_credits' => $modificationsCredits,
            'engagements_anterieurs' => $engagementsAnterieurs,
            'disponible_avant' => $disponibleAvant,
            'depenses_jour' => $montant,
            'nouveau_disponible' => $nouveauDisponible,
        ];
    }
}
