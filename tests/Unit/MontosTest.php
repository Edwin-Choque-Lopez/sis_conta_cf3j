<?php

namespace Tests\Unit;

use App\Support\Montos;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

// Montos en centavos enteros y su literal en letras
class MontosTest extends TestCase
{
    // Convierte texto a centavos sin pasar por float
    public function test_convierte_texto_a_centavos(): void
    {
        $this->assertSame(0, Montos::aCentavos(''));
        $this->assertSame(1050, Montos::aCentavos('10.5'));
        $this->assertSame(1005, Montos::aCentavos('10.05'));
        $this->assertSame(999999999999999, Montos::aCentavos('9999999999999.99'));
        $this->assertSame(30, Montos::aCentavos('0.1') + Montos::aCentavos('0.2'));
        $this->assertSame('1050.00', Montos::desdeCentavos(105000));
        $this->assertSame('1,234,567.89', Montos::mostrar(123456789));
        $this->assertSame('-1,050.05', Montos::mostrar(-105005));
        $this->assertSame('-0.50', Montos::desdeCentavos(-50));
    }

    // Rechaza formatos que no son montos
    public function test_rechaza_montos_invalidos(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Montos::aCentavos('1,5');
    }

    // Escribe el monto en letras como en los comprobantes bolivianos
    public function test_escribe_el_literal(): void
    {
        $this->assertSame('CERO 50/100 BOLIVIANOS', Montos::literal(50));
        $this->assertSame('CIEN 00/100 BOLIVIANOS', Montos::literal(10000));
        $this->assertSame('CIENTO UNO 00/100 BOLIVIANOS', Montos::literal(10100));
        $this->assertSame('UN MIL CINCUENTA 50/100 BOLIVIANOS', Montos::literal(105050));
        $this->assertSame('VEINTIÚN MIL QUINIENTOS 00/100 DÓLARES AMERICANOS', Montos::literal(2150000, 'USD'));
        $this->assertSame('UN MILLÓN DOSCIENTOS MIL 00/100 BOLIVIANOS', Montos::literal(120000000));
        $this->assertSame('TRES MILLONES CUARENTA Y CINCO 00/100 BOLIVIANOS', Montos::literal(300004500));
    }
}
