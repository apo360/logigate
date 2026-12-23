<?php

namespace App\Services;

use InvalidArgumentException;

final class ValorPorExtenso
{
    public function format(float $valor): string
    {
        if (! is_finite($valor) || $valor < 0 || $valor > 999999999999.99) {
            throw new InvalidArgumentException('Valor fora do intervalo permitido.');
        }
        $centimos = (int) round($valor * 100);
        $inteiro = intdiv($centimos, 100);
        $texto = $this->numero($inteiro).($inteiro > 0 && $inteiro % 1000000 === 0 ? ' de' : '').($inteiro === 1 ? ' kwanza' : ' kwanzas');
        if ($centimos % 100 !== 0) {
            $texto .= ' e '.$this->numero($centimos % 100).($centimos % 100 === 1 ? ' cêntimo' : ' cêntimos');
        }

        return ucfirst($texto);
    }

    private function numero(int $numero): string
    {
        $pequenos = ['zero', 'um', 'dois', 'três', 'quatro', 'cinco', 'seis', 'sete', 'oito', 'nove', 'dez', 'onze', 'doze', 'treze', 'catorze', 'quinze', 'dezasseis', 'dezassete', 'dezoito', 'dezanove'];
        if ($numero < 20) {
            return $pequenos[$numero];
        }
        if ($numero < 100) {
            return ['', '', 'vinte', 'trinta', 'quarenta', 'cinquenta', 'sessenta', 'setenta', 'oitenta', 'noventa'][intdiv($numero, 10)]
                .($numero % 10 ? ' e '.$this->numero($numero % 10) : '');
        }
        if ($numero < 1000) {
            if ($numero === 100) {
                return 'cem';
            }

            return ['', 'cento', 'duzentos', 'trezentos', 'quatrocentos', 'quinhentos', 'seiscentos', 'setecentos', 'oitocentos', 'novecentos'][intdiv($numero, 100)]
                .($numero % 100 ? ' e '.$this->numero($numero % 100) : '');
        }
        foreach ([1000000000 => ['mil milhões', 'mil milhões'], 1000000 => ['milhão', 'milhões'], 1000 => ['mil', 'mil']] as $escala => $nomes) {
            if ($numero >= $escala) {
                $grupo = intdiv($numero, $escala);
                $prefixo = in_array($escala, [1000, 1000000000], true) && $grupo === 1 ? $nomes[0] : $this->numero($grupo).' '.$nomes[$grupo === 1 ? 0 : 1];
                $resto = $numero % $escala;

                return $prefixo.($resto ? ($resto < 100 || $resto % 100 === 0 ? ' e ' : ' ').$this->numero($resto) : '');
            }
        }

        return '';
    }
}
