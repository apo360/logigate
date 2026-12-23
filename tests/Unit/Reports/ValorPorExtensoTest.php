<?php

namespace Tests\Unit\Reports;

use App\Services\ValorPorExtenso;
use PHPUnit\Framework\TestCase;

class ValorPorExtensoTest extends TestCase
{
    public function test_amounts_can_be_formatted_repeatedly_without_global_state(): void
    {
        $service = new ValorPorExtenso;
        self::assertSame('Zero kwanzas', $service->format(0));
        self::assertSame('Um kwanza e um cêntimo', $service->format(1.01));
        self::assertSame('Cento e vinte e três kwanzas e quarenta e cinco cêntimos', $service->format(123.45));
        self::assertSame('Mil e cem kwanzas', $service->format(1100));
        self::assertSame('Dois milhões de kwanzas', $service->format(2000000));
    }
}
