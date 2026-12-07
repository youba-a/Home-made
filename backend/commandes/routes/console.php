<?php

use App\Models\Commande;
use App\Services\AchatService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('commandes:reprendre', function (AchatService $achats): void {
    $commandes = Commande::query()
        ->where('statut', 'EN_COURS')
        ->orderBy('id')
        ->limit(50)
        ->get();

    foreach ($commandes as $commande) {
        $achats->finaliser($commande);
    }

    $this->info("Commandes vérifiées : {$commandes->count()}");
})->purpose('Finaliser les commandes restées EN_COURS après une indisponibilité de Catalogue');

Schedule::command('commandes:reprendre')->everyMinute();
