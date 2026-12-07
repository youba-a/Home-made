<?php

namespace Tests\Unit;

use App\Services\DisponibiliteService;
use DomainException;
use PHPUnit\Framework\TestCase;

class DisponibiliteServiceTest extends TestCase
{
    public function test_buying_three_portions_when_only_two_remain_fails(): void
    {
        $service = new DisponibiliteService;

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Il ne reste pas assez de portions pour cette commande.');

        $service->verifierPortionsDisponibles(portionsRestantes: 2, quantiteDemandee: 3);
    }

    public function test_buying_two_portions_when_two_remain_succeeds(): void
    {
        $service = new DisponibiliteService;

        $service->verifierPortionsDisponibles(portionsRestantes: 2, quantiteDemandee: 2);

        $this->addToAssertionCount(1);
    }
}
