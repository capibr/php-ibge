<?php

declare(strict_types=1);

namespace Capibr\Ibge;

use Capibr\Core\Support\Uf;

/**
 * Os estados e os municípios da Divisão Territorial Brasileira (DTB) do IBGE.
 *
 * Funções estáticas que espelham as do TypeScript:
 *
 * | PHP                                            | TypeScript                               |
 * | ---------------------------------------------- | ---------------------------------------- |
 * | `Ibge::findState($codeOrUf)`                   | `findState(codeOrUf)`                    |
 * | `Ibge::states()`                               | `states()`                               |
 * | `Ibge::findMunicipality($code)`                | `findMunicipality(code)`                 |
 * | `Ibge::municipalities($codeOrUf)`              | `municipalities(codeOrUf?)`              |
 * | `Ibge::searchMunicipalities($name, $codeOrUf)` | `searchMunicipalities(name, codeOrUf?)`  |
 * | `Ibge::isValidMunicipalityCode($code)`         | `isValidMunicipalityCode(code)`          |
 *
 * @api
 */
final class Ibge
{
    /** As letras acentuadas que a busca troca pela letra sem acento. */
    private const PLAIN = [
        'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A', 'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
        'Ç' => 'C', 'ç' => 'c',
        'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I', 'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
        'Ñ' => 'N', 'ñ' => 'n',
        'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U', 'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
        'Ý' => 'Y', 'ý' => 'y', 'ÿ' => 'y',
    ];

    /**
     * A UF dada pelo código IBGE ou pela sigla, ou null quando não é uma das 27.
     *
     * @param int|string $codeOrUf O código (51 ou '51') ou a sigla, lida por {@see Uf::normalize()}
     *                             ('MT', ' mt '; 'M T' não é UF). Só o que trim() tira sai das
     *                             pontas.
     */
    public static function findState(int|string $codeOrUf): ?StateInfo
    {
        $code = self::stateCode($codeOrUf);

        return $code === null ? null : self::toState($code);
    }

    /**
     * As 27 UFs, em ordem de código IBGE.
     *
     * @return list<StateInfo>
     */
    public static function states(): array
    {
        return array_map(self::toState(...), array_keys(Data::STATES));
    }

    /**
     * O município do código IBGE de sete dígitos, ou null quando o código não está na tabela.
     *
     * @param int|string $code O código como inteiro (5103403) ou string ('5103403'); só o que
     *                         trim() tira sai das pontas.
     */
    public static function findMunicipality(int|string $code): ?Municipality
    {
        $digits = self::municipalityDigits($code);
        if ($digits === null || !array_key_exists((int) $digits, Data::MUNICIPALITIES)) {
            return null;
        }

        return self::toMunicipality((int) $digits);
    }

    /**
     * Os municípios em ordem de código IBGE: todos, ou só os de uma UF. Uma UF desconhecida
     * dá [].
     *
     * @param int|string|null $codeOrUf A UF, como em {@see self::findState()}; com null, todos os
     *                                  municípios.
     * @return list<Municipality>
     */
    public static function municipalities(int|string|null $codeOrUf = null): array
    {
        $state = null;
        if ($codeOrUf !== null) {
            $state = self::stateCode($codeOrUf);
            if ($state === null) {
                return [];
            }
        }
        $list = [];
        foreach (array_keys(Data::MUNICIPALITIES) as $code) {
            if ($state === null || intdiv($code, 100000) === $state) {
                $list[] = self::toMunicipality($code);
            }
        }

        return $list;
    }

    /**
     * Os municípios cujo nome contém $name, sem diferença de acento, caixa ou pontuação ('sao
     * paulo' acha São Paulo; 'd oeste' acha Alta Floresta D'Oeste). Primeiro o nome igual,
     * depois os que começam pelo texto, depois os que o contêm; em cada grupo, em ordem de
     * código. Um texto sem letra nem dígito dá [].
     *
     * @param string $name O texto procurado.
     * @param int|string|null $codeOrUf Só os municípios desta UF, como em
     *                                  {@see self::findState()}; uma UF desconhecida dá []. Com
     *                                  null, todas.
     * @return list<Municipality>
     */
    public static function searchMunicipalities(string $name, int|string|null $codeOrUf = null): array
    {
        $state = null;
        if ($codeOrUf !== null) {
            $state = self::stateCode($codeOrUf);
            if ($state === null) {
                return [];
            }
        }
        $query = self::fold($name);
        if ($query === '') {
            return [];
        }
        $groups = [[], [], []];
        foreach (Data::MUNICIPALITIES as $code => $row) {
            if ($state !== null && intdiv($code, 100000) !== $state) {
                continue;
            }
            $folded = self::fold($row[0]);
            $at = strpos($folded, $query);
            if ($at === false) {
                continue;
            }
            $groups[$folded === $query ? 0 : ($at === 0 ? 1 : 2)][] = self::toMunicipality($code);
        }

        return array_merge(...$groups);
    }

    /**
     * True quando $code é um código de município válido: sete dígitos, os dois primeiros de uma
     * das 27 UFs e o sétimo igual ao dígito verificador da regra do IBGE; ou um código da
     * tabela, que inclui os nove que o IBGE publicou com um dígito fora da regra (como 2201919,
     * Bom Princípio do Piauí). Um código válido pode ainda não estar na tabela: use
     * {@see self::findMunicipality()} para saber se o município existe.
     *
     * @param int|string $code O código, como em {@see self::findMunicipality()}.
     */
    public static function isValidMunicipalityCode(int|string $code): bool
    {
        $digits = self::municipalityDigits($code);
        if ($digits === null) {
            return false;
        }
        if (array_key_exists((int) $digits, Data::MUNICIPALITIES)) {
            return true;
        }

        return array_key_exists((int) substr($digits, 0, 2), Data::STATES)
            && self::checkDigit($digits) === (int) $digits[6];
    }

    /** O código da UF dada pelo código IBGE (51, '51') ou pela sigla ('MT', ' mt '). */
    private static function stateCode(int|string $codeOrUf): ?int
    {
        $value = trim((string) $codeOrUf);
        $uf = Uf::normalize($value);
        foreach (Data::STATES as $code => $row) {
            if ($row[0] === $uf || (string) $code === $value) {
                return $code;
            }
        }

        return null;
    }

    /** Os sete dígitos ASCII de um código de município, ou null quando o valor não tem essa forma. */
    private static function municipalityDigits(int|string $code): ?string
    {
        $value = trim((string) $code);

        return preg_match('/^[0-9]{7}$/', $value) === 1 ? $value : null;
    }

    /**
     * O dígito verificador de um código de município, pela regra do IBGE: os seis primeiros
     * dígitos com pesos 1, 2, 1, 2, 1, 2; de um produto de dois dígitos somam-se os dígitos; o
     * verificador é o que falta para a soma chegar à dezena seguinte (0 quando ela já é uma
     * dezena).
     */
    private static function checkDigit(string $digits): int
    {
        $total = 0;
        for ($i = 0; $i < 6; $i++) {
            $product = (int) $digits[$i] * ($i % 2 === 0 ? 1 : 2);
            $total += $product > 9 ? $product - 9 : $product;
        }

        return (10 - $total % 10) % 10;
    }

    private static function toState(int $code): StateInfo
    {
        [$uf, $name, $region] = Data::STATES[$code];

        return new StateInfo($code, $uf, $name, Region::from($region));
    }

    private static function toMunicipality(int $code): Municipality
    {
        [$name, $immediate] = Data::MUNICIPALITIES[$code];
        [$immediateName, $intermediate] = Data::IMMEDIATE_REGIONS[$immediate];

        return new Municipality(
            $code,
            $name,
            Data::STATES[intdiv($code, 100000)][0],
            $intermediate,
            Data::INTERMEDIATE_REGIONS[$intermediate],
            $immediate,
            $immediateName,
        );
    }

    /**
     * Prepara um nome para a busca: tira os sinais diacríticos combinantes, troca as letras
     * acentuadas pela letra sem acento, põe em minúscula só as letras ASCII e junta cada trecho
     * de caracteres que não são letra ASCII nem dígito num espaço, sem espaço nas pontas
     * ("Alta Floresta D'Oeste" vira 'alta floresta d oeste'). Um texto que não é UTF-8 válido
     * dá ''.
     */
    private static function fold(string $value): string
    {
        $unmarked = preg_replace('/[\x{0300}-\x{036F}]/u', '', $value) ?? '';
        $plain = strtolower(strtr($unmarked, self::PLAIN));

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $plain) ?? '', ' ');
    }
}
