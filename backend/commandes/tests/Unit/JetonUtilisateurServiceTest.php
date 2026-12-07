<?php

namespace Tests\Unit;

use App\Services\JetonUtilisateurService;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class JetonUtilisateurServiceTest extends TestCase
{
    public function test_it_authenticates_a_valid_signed_token(): void
    {
        config()->set('services.catalogue.internal_token', 'secret-test');

        $payload = rtrim(strtr(base64_encode(json_encode([
            'uid' => 42,
            'nom' => 'Camille Martin',
            'exp' => time() + 300,
        ], JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
        $token = $payload.'.'.hash_hmac('sha256', $payload, 'secret-test');

        $request = Request::create('/api/v1/commandes/achats', 'GET', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$token,
        ]);

        $user = (new JetonUtilisateurService())->authentifier($request);

        $this->assertSame(['id' => 42, 'nom' => 'Camille Martin'], $user);
    }

    public function test_it_rejects_a_tampered_token(): void
    {
        config()->set('services.catalogue.internal_token', 'secret-test');

        $request = Request::create('/api/v1/commandes/achats', 'GET', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer faux.jeton',
        ]);

        $this->expectException(HttpException::class);
        (new JetonUtilisateurService())->authentifier($request);
    }
}
