<?php

namespace App\Services;

use Illuminate\Http\Request;

/**
 * Authentification inter-services : vérifie le jeton Bearer signé (HMAC)
 * émis par Catalogue et renvoie l'identifiant et le nom de l'utilisateur.
 */
class JetonUtilisateurService
{
    /**
     * @return array{id: int, nom: string}
     */
    public function authentifier(Request $request): array
    {
        $secret = (string) config('services.catalogue.internal_token');
        if ($secret === '') {
            abort(503, 'La liaison d’authentification inter-services n’est pas configurée.');
        }

        $bearer = (string) $request->bearerToken();
        $parts = explode('.', $bearer, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            abort(401, 'Connecte-toi pour effectuer cette opération.');
        }

        [$encodedPayload, $signature] = $parts;
        $attendue = hash_hmac('sha256', $encodedPayload, $secret);

        if (! hash_equals($attendue, $signature)) {
            abort(401, 'Session invalide. Reconnecte-toi.');
        }

        $json = base64_decode(strtr($encodedPayload, '-_', '+/'), true);
        $payload = is_string($json) ? json_decode($json, true) : null;

        if (! is_array($payload) || empty($payload['uid']) || empty($payload['exp']) || (int) $payload['exp'] < time()) {
            abort(401, 'Ta session a expiré. Reconnecte-toi.');
        }

        return [
            'id' => (int) $payload['uid'],
            'nom' => (string) ($payload['nom'] ?? ''),
        ];
    }
}
