<?php

declare(strict_types=1);

use Capibr\Ibge\Ibge;
use Capibr\Ibge\Municipality;
use Capibr\Ibge\StateInfo;

/*
 * Paridade entre linguagens: spec/ibge.json, na raiz do repositório, é lido por este
 * arquivo, por packages/js/ibge/tests/parity.test.ts e pelos testes de paridade de Python
 * e Java. Inclua ou altere casos só nesse JSON.
 */

/**
 * Sobe a partir de $start até o spec/$file mais próximo, para o teste funcionar em
 * qualquer cópia do pacote (o Infection o roda a partir de um diretório temporário).
 */
function ibgeSpecPath(string $start, string $file): string
{
    $dir = $start;
    while (!is_file($dir . '/spec/' . $file)) {
        $parent = dirname($dir);
        if ($parent === $dir) {
            throw new RuntimeException("spec/{$file} not found above {$start}");
        }
        $dir = $parent;
    }

    return $dir . '/spec/' . $file;
}

/** O SHA-256 das linhas, cada uma terminada por quebra de linha, como o spec o descreve. */
function ibgeDigest(array $lines): string
{
    return hash('sha256', implode('', array_map(fn (string $line): string => $line . "\n", $lines)));
}

/** @var array<string, mixed> $spec */
$spec = json_decode((string) file_get_contents(ibgeSpecPath(__DIR__, 'ibge.json')), true, 512, JSON_THROW_ON_ERROR);

describe('Parity: spec/ibge.json, same answers in every language', function () use ($spec) {
    it('is the IBGE spec', function () use ($spec) {
        expect($spec['document'])->toBe('ibge')
            ->and($spec['findState'])->not->toBeEmpty();
    });

    it("lists {$spec['stateCount']} states, the same in every language", function () use ($spec) {
        $states = array_map(fn (StateInfo $s): array => $s->toArray(), Ibge::states());
        expect($states)->toHaveCount($spec['stateCount'])
            ->and($states)->toBe($spec['states'])
            ->and(ibgeDigest(array_map(fn (array $s): string => implode('|', $s), $states)))
            ->toBe($spec['statesSha256']);
    });

    it("lists {$spec['municipalityCount']} municipalities, the same in every language", function () use ($spec) {
        $all = Ibge::municipalities();
        $lines = array_map(fn (Municipality $m): string => implode('|', $m->toArray()), $all);
        expect($all)->toHaveCount($spec['municipalityCount'])
            ->and(ibgeDigest($lines))->toBe($spec['municipalitiesSha256']);
    });

    it('accepts the codes the IBGE published with a check digit outside the rule', function () use ($spec) {
        foreach ($spec['checkDigitExceptions'] as $code) {
            expect(Ibge::isValidMunicipalityCode($code))->toBeTrue()
                ->and(Ibge::findMunicipality($code)?->code)->toBe($code);
        }
    });

    foreach ($spec['findState'] as $i => $case) {
        $name = sprintf('findState case %d reads %s', $i, json_encode($case['input'], JSON_THROW_ON_ERROR));
        it($name, function () use ($case) {
            expect(Ibge::findState($case['input'])?->toArray())->toBe($case['state']);
        });
    }

    foreach ($spec['findMunicipality'] as $i => $case) {
        $name = sprintf('findMunicipality case %d reads %s', $i, json_encode($case['input'], JSON_THROW_ON_ERROR));
        it($name, function () use ($case) {
            expect(Ibge::findMunicipality($case['input'])?->toArray())->toBe($case['municipality']);
        });
    }

    foreach ($spec['isValidMunicipalityCode'] as $i => $case) {
        $name = sprintf('isValidMunicipalityCode case %d reads %s', $i, json_encode($case['input'], JSON_THROW_ON_ERROR));
        it($name, function () use ($case) {
            expect(Ibge::isValidMunicipalityCode($case['input']))->toBe($case['valid']);
        });
    }

    foreach ($spec['municipalities'] as $i => $case) {
        $name = sprintf('municipalities case %d reads %s', $i, json_encode($case['uf'] ?? 'nothing', JSON_THROW_ON_ERROR));
        it($name, function () use ($case) {
            $list = array_key_exists('uf', $case) ? Ibge::municipalities($case['uf']) : Ibge::municipalities();
            expect($list)->toHaveCount($case['count'])
                ->and(($list[0] ?? null)?->code)->toBe($case['first'] ?? null)
                ->and(($list[count($list) - 1] ?? null)?->code)->toBe($case['last'] ?? null);
        });
    }

    foreach ($spec['searchMunicipalities'] as $i => $case) {
        $name = sprintf('searchMunicipalities case %d reads %s', $i, json_encode($case['name'], JSON_THROW_ON_ERROR));
        it($name, function () use ($case) {
            $list = array_key_exists('uf', $case)
                ? Ibge::searchMunicipalities($case['name'], $case['uf'])
                : Ibge::searchMunicipalities($case['name']);
            expect(array_map(fn (Municipality $m): int => $m->code, $list))->toBe($case['codes']);
        });
    }
});
