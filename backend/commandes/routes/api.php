<?php

use App\Http\Controllers\Api\V1\CommandeController;
use App\Http\Controllers\Api\V1\PropositionPrixController;
use App\Http\Controllers\Api\V1\SanteController;
use Illuminate\Support\Facades\Route;

Route::get('/v1/commandes/sante', [SanteController::class, 'show'])
    ->name('api.v1.commandes.sante');

Route::get('/v1/commandes/achats', [CommandeController::class, 'achats'])
    ->name('api.v1.commandes.achats');

Route::get('/v1/commandes/ventes', [CommandeController::class, 'ventes'])
    ->name('api.v1.commandes.ventes');

Route::post('/v1/commandes', [CommandeController::class, 'store'])
    ->name('api.v1.commandes.store');

Route::get('/v1/propositions/envoyees', [PropositionPrixController::class, 'envoyees'])
    ->name('api.v1.propositions.envoyees');

Route::get('/v1/propositions/recues', [PropositionPrixController::class, 'recues'])
    ->name('api.v1.propositions.recues');

Route::post('/v1/propositions', [PropositionPrixController::class, 'store'])
    ->name('api.v1.propositions.store');

Route::patch('/v1/propositions/{proposition}', [PropositionPrixController::class, 'decide'])
    ->whereNumber('proposition')
    ->name('api.v1.propositions.decide');

Route::post('/v1/propositions/{proposition}/annuler', [PropositionPrixController::class, 'cancel'])
    ->whereNumber('proposition')
    ->name('api.v1.propositions.cancel');
