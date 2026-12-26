<?php

declare(strict_types=1);

use Capibr\Ibge\Ibge;
use Capibr\Ibge\Municipality;
use Capibr\Ibge\Region;
use Capibr\Ibge\StateInfo;

/** O dígito verificador pela regra do IBGE, escrito de novo aqui para conferir a tabela. */
function ibgeRuleDigit(string $firstSix): int
{
    $total = 0;
    foreach (str_split($firstSix) as $i => $digit) {
        $product = (int) $digit * ($i % 2 === 0 ? 1 : 2);
        $total += intdiv($product, 10) + $product % 10;
    }

    return (10 - $total % 10) % 10;
}

/** @return list<int> */
function ibgeCodes(array $list): array
{
    return array_map(fn (Municipality $m): int => $m->code, $list);
}

describe('states() and findState()', function () {
    it('lists the 27 UFs in code order, with their macro-region', function () {
        $all = Ibge::states();
        expect($all)->toHaveCount(27)
            ->and($all[0])->toEqual(new StateInfo(11, 'RO', 'Rondônia', Region::North))
            ->and($all[26])->toEqual(new StateInfo(53, 'DF', 'Distrito Federal', Region::CenterWest));
        foreach ($all as $state) {
            $expected = [1 => Region::North, Region::Northeast, Region::Southeast, Region::South, Region::CenterWest];
            expect($state->region)->toBe($expected[intdiv($state->code, 10)]);
        }
    });

    it('finds a UF by code or abbreviation', function () {
        $mt = new StateInfo(51, 'MT', 'Mato Grosso', Region::CenterWest);
        expect(Ibge::findState('MT'))->toEqual($mt)
            ->and(Ibge::findState(51))->toEqual($mt)
            ->and(Ibge::findState('51'))->toEqual($mt)
            ->and(Ibge::findState('  51  '))->toEqual($mt)
            ->and(Ibge::findState("\0\x0B51\t\r\n "))->toEqual($mt)
            ->and(Ibge::findState('  mt  '))->toEqual($mt);
    });

    it('rejects what names no UF', function () {
        foreach (['5 1', '051', '51 1', 'MTT', 'M', '1', ''] as $value) {
            expect(Ibge::findState($value))->toBeNull();
        }
    });

    it('gives the TypeScript keys', function () {
        expect(Ibge::findState('DF')?->toArray())->toBe([
            'code' => 53,
            'uf' => 'DF',
            'name' => 'Distrito Federal',
            'region' => 'Centro-Oeste',
        ]);
    });
});

describe('findMunicipality()', function () {
    it('finds a municipality by its seven-digit code', function () {
        $cuiaba = new Municipality(5103403, 'Cuiabá', 'MT', 5101, 'Cuiabá', 510001, 'Cuiabá');
        expect(Ibge::findMunicipality('5103403'))->toEqual($cuiaba)
            ->and(Ibge::findMunicipality(5103403))->toEqual($cuiaba)
            ->and(Ibge::findMunicipality('  5103403  '))->toEqual($cuiaba)
            ->and(Ibge::findMunicipality("\0\x0B5103403\t\r\n "))->toEqual($cuiaba)
            ->and(Ibge::findMunicipality(1100015)?->name)->toBe("Alta Floresta D'Oeste")
            ->and(Ibge::findMunicipality(5300108)?->toArray())->toBe([
                'code' => 5300108,
                'name' => 'Brasília',
                'uf' => 'DF',
                'intermediateRegionCode' => 5301,
                'intermediateRegionName' => 'Distrito Federal',
                'immediateRegionCode' => 530001,
                'immediateRegionName' => 'Distrito Federal',
            ]);
    });

    it('rejects what is not a code in the table', function () {
        foreach (['5103404', '510340', '51034030', '5103 403', '5103403x', '', "5103403\n0"] as $value) {
            expect(Ibge::findMunicipality($value))->toBeNull();
        }
    });
});

describe('the embedded table', function () {
    it('resolves every municipality to its UF and regions', function () {
        $all = Ibge::municipalities();
        $ufs = [];
        foreach (Ibge::states() as $state) {
            $ufs[$state->code] = $state->uf;
        }
        expect($all)->toHaveCount(5571)
            ->and($all[0]->code)->toBe(1100015)
            ->and($all[5570]->code)->toBe(5300108);
        $previous = 0;
        foreach ($all as $m) {
            expect($m->code)->toBeGreaterThan($previous)
                ->and($m->uf)->toBe($ufs[intdiv($m->code, 100000)])
                ->and(intdiv($m->intermediateRegionCode, 100))->toBe(intdiv($m->code, 100000))
                ->and(intdiv($m->immediateRegionCode, 10000))->toBe(intdiv($m->code, 100000))
                ->and($m->intermediateRegionName)->not->toBe('')
                ->and($m->immediateRegionName)->not->toBe('');
            $previous = $m->code;
        }
    });

    it('splits the municipalities among the UFs', function () {
        $total = 0;
        foreach (Ibge::states() as $state) {
            $total += count(Ibge::municipalities($state->uf));
        }
        expect($total)->toBe(5571)
            ->and(array_map(fn (Municipality $m): string => $m->name, Ibge::municipalities('DF')))->toBe(['Brasília'])
            ->and(Ibge::municipalities('MT'))->toHaveCount(142)
            ->and(Ibge::municipalities('SP'))->toHaveCount(645)
            ->and(Ibge::municipalities('MG'))->toHaveCount(853);
    });

    it('follows the check digit rule but for nine codes', function () {
        $exceptions = [];
        foreach (Ibge::municipalities() as $m) {
            $code = (string) $m->code;
            if (ibgeRuleDigit(substr($code, 0, 6)) !== (int) $code[6]) {
                $exceptions[] = $m->code;
            }
        }
        expect($exceptions)->toBe([2201919, 2201988, 2202251, 2611533, 3117836, 3152131, 4305871, 5203939, 5203962]);
    });
});

describe('isValidMunicipalityCode()', function () {
    it('accepts, among the ten last digits of a code, the table one and the rule one', function () {
        $known = array_flip(ibgeCodes(Ibge::municipalities()));
        foreach (Ibge::municipalities() as $m) {
            $prefix = substr((string) $m->code, 0, 6);
            for ($digit = 0; $digit <= 9; $digit++) {
                $code = $prefix . $digit;
                $expected = isset($known[(int) $code]) || $digit === ibgeRuleDigit($prefix);
                if (Ibge::isValidMunicipalityCode($code) !== $expected) {
                    throw new RuntimeException("isValidMunicipalityCode({$code}) is not " . var_export($expected, true));
                }
            }
        }
        expect(true)->toBeTrue();
    });

    it('needs the code of a UF in the first two digits', function () {
        foreach (['00', '10', '18', '20', '30', '34', '36', '40', '44', '49', '54', '99'] as $uf) {
            $prefix = $uf . '0000';
            expect(Ibge::isValidMunicipalityCode($prefix . ibgeRuleDigit($prefix)))->toBeFalse();
        }
        expect(Ibge::isValidMunicipalityCode('510000' . ibgeRuleDigit('510000')))->toBeTrue();
    });

    it('reads only seven ASCII digits, trimmed as trim() trims', function () {
        expect(Ibge::isValidMunicipalityCode('  5103403  '))->toBeTrue()
            ->and(Ibge::isValidMunicipalityCode('51034039'))->toBeFalse()
            ->and(Ibge::isValidMunicipalityCode('95103403'))->toBeFalse()
            ->and(Ibge::isValidMunicipalityCode('5103403x'))->toBeFalse()
            ->and(Ibge::isValidMunicipalityCode('x5103403'))->toBeFalse()
            ->and(Ibge::isValidMunicipalityCode('51 03403'))->toBeFalse()
            ->and(Ibge::isValidMunicipalityCode("5103403\n9"))->toBeFalse();
    });
});

describe('municipalities()', function () {
    it('lists every municipality without a UF or with null', function () {
        expect(Ibge::municipalities())->toHaveCount(5571)
            ->and(Ibge::municipalities(null))->toHaveCount(5571);
    });

    it('takes the UF by code or abbreviation and gives [] for an unknown one', function () {
        expect(Ibge::municipalities(51))->toEqual(Ibge::municipalities('MT'))
            ->and(Ibge::municipalities(' 51 '))->toEqual(Ibge::municipalities('mt'))
            ->and(Ibge::municipalities('XX'))->toBe([])
            ->and(Ibge::municipalities(10))->toBe([]);
    });
});

describe('searchMunicipalities()', function () {
    it('puts the exact name first, then prefixes, then the rest, each in code order', function () {
        $names = array_map(fn (Municipality $m): string => $m->name, Ibge::searchMunicipalities('São Paulo'));
        expect($names)->toBe(['São Paulo', 'São Paulo de Olivença', 'São Paulo do Potengi', 'São Paulo das Missões']);
    });

    it('ignores accents, case and punctuation, and trims spaces', function () {
        foreach (['Cuiabá', 'cuiaba', 'CUIABA', '  cuiabá!  ', "Cuiaba\u{0301}", '-cuiaba-'] as $query) {
            expect(ibgeCodes(Ibge::searchMunicipalities($query)))->toBe([5103403]);
        }
        expect(ibgeCodes(Ibge::searchMunicipalities("alta floresta d'oeste")))->toBe([1100015])
            ->and(ibgeCodes(Ibge::searchMunicipalities('alta  floresta  d oeste')))->toBe([1100015]);
    });

    it('gives [] for a query with no letter or digit, or that is not UTF-8', function () {
        foreach (['', ' ', '!!!', "'", "\u{0301}", "\u{00d7}", "\u{ff43}\u{ff55}", "cuiab\xff"] as $query) {
            expect(Ibge::searchMunicipalities($query))->toBe([]);
        }
    });

    it('keeps a non-ASCII letter it does not know as a separator', function () {
        expect(ibgeCodes(Ibge::searchMunicipalities("cuiab\u{00e6}")))
            ->toBe(ibgeCodes(Ibge::searchMunicipalities('cuiab')));
    });

    it('filters by UF, by code or abbreviation', function () {
        expect(ibgeCodes(Ibge::searchMunicipalities('bom jesus', 'PI')))->toBe([2201903])
            ->and(Ibge::searchMunicipalities('bom jesus', 22))->toEqual(Ibge::searchMunicipalities('bom jesus', 'PI'))
            ->and(Ibge::searchMunicipalities('bom jesus', null))->toEqual(Ibge::searchMunicipalities('bom jesus'))
            ->and(Ibge::searchMunicipalities('bom jesus', 'XX'))->toBe([])
            ->and(Ibge::searchMunicipalities('', 'XX'))->toBe([]);
    });
});
