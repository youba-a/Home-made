<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['annonce_id', 'acheteur_id', 'acheteur_nom', 'vendeur_id', 'montant', 'statut', 'decision_at'])]
class PropositionPrix extends Model
{
    protected $table = 'propositions_prix';

    protected function casts(): array
    {
        return [
            'montant' => 'decimal:2',
            'decision_at' => 'datetime',
        ];
    }
}
