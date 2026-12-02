<?php

namespace App\Tests;

/** Tarifs par défaut de la compagnie : donnés aux nouvelles dates, reportés sur demande aux dates à venir seulement. */
class CompanyRatesTest extends ApiTestCase
{
    public function testDefaultRates(): void
    {
        $this->login();
        [$cid, [$show]] = $this->buildCompany();
        $c = $this->call('GET', "/api/companies/$cid");
        self::assertEquals(['mealRate' => 21.4, 'breakfastRate' => 7, 'nightRate' => 0, 'truckRate' => 1.1, 'vatRate' => 5.5], $c['defaultRates']);
        $today = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris'));
        $past = $this->call('POST', "/api/shows/$show/events", ['venue' => 'Passée', 'firstDate' => $today->modify('-20 days')->format('Y-m-d')]);
        self::assertEquals(21.4, $past['rates']['mealRate']);

        // Nouveaux tarifs : pour les nouvelles dates ; les dates existantes ne changent pas
        $c = $this->call('PUT', "/api/companies/$cid/rates", ['mealRate' => '22,10', 'breakfastRate' => '7.5', 'nightRate' => '0', 'truckRate' => '1.2', 'vatRate' => '5.5']);
        self::assertEquals(22.1, $c['defaultRates']['mealRate']);
        $next = $this->call('POST', "/api/shows/$show/events", ['venue' => 'Nouvelle', 'firstDate' => $today->modify('+30 days')->format('Y-m-d')]);
        self::assertEquals([22.1, 7.5, 1.2], [$next['rates']['mealRate'], $next['rates']['breakfastRate'], $next['rates']['truckRate']]);
        self::assertEquals(21.4, $this->call('GET', "/api/events/{$past['id']}")['rates']['mealRate']);
        $this->call('PUT', "/api/companies/$cid/rates", ['mealRate' => '-1', 'breakfastRate' => '7', 'nightRate' => '0', 'truckRate' => '1', 'vatRate' => '5.5']);
        self::assertSame(400, $this->code());

        // Appliquer aux dates à venir : la date future suit, la date passée non ; le cachet ne bouge pas
        $future = $this->call('POST', "/api/shows/$show/events", ['venue' => 'Future', 'firstDate' => $today->modify('+60 days')->format('Y-m-d')]);
        $this->call('PUT', "/api/events/{$future['id']}/rates", ['fee' => '5000'] + $future['rates']);
        $this->call('PUT', "/api/companies/$cid/rates", ['mealRate' => '23', 'breakfastRate' => '8', 'nightRate' => '50', 'truckRate' => '1.3', 'vatRate' => '10']);
        $this->call('POST', "/api/companies/$cid/rates/apply");
        self::assertSame(200, $this->code());
        $f = $this->call('GET', "/api/events/{$future['id']}")['rates'];
        self::assertEquals([23, 8, 50, 1.3, 10, 5000], [$f['mealRate'], $f['breakfastRate'], $f['nightRate'], $f['truckRate'], $f['vatRate'], $f['fee']]);
        self::assertEquals(21.4, $this->call('GET', "/api/events/{$past['id']}")['rates']['mealRate']);

        // Droits : « Paramètres de la compagnie » pour les tarifs, et aussi « Modifier le devis » pour les appliquer
        $this->createUser('lea@test.io', 'lea-password-123');
        $this->grant(['lea@test.io'], ['company.view', 'company.manage'], [$cid]);
        $this->login('lea@test.io', 'lea-password-123');
        $this->call('PUT', "/api/companies/$cid/rates", ['mealRate' => '21.4', 'breakfastRate' => '7', 'nightRate' => '0', 'truckRate' => '1.1', 'vatRate' => '5.5']);
        self::assertSame(200, $this->code());
        $this->call('POST', "/api/companies/$cid/rates/apply");
        self::assertSame(403, $this->code());
    }
}
