<?php

namespace App\Tests;

/** Devis rédigés : numérotation, totaux, défraiements repris du dernier devis du spectacle, PDF, création de la date pré-remplie, droits. */
class QuotesTest extends ApiTestCase
{
    public function testQuoteToEvent(): void
    {
        $this->login();
        [$cid, [$a, $b]] = $this->buildCompany();
        $yy = date('y');

        $q = $this->call('POST', "/api/companies/$cid/quotes", ['showId' => $a]);
        self::assertSame(["$yy-01", 'draft', $a, 21.4, []], [$q['number'], $q['status'], $q['showId'], $q['mealRate'], $q['days']]);
        $id = $q['id'];

        $data = ['number' => "$yy-01", 'showId' => $a, 'issuedOn' => '2026-12-02', 'validUntil' => '2027-01-31', 'organizer' => "Ville de Saint-Louis\nà l'attn de Prénom NOM",
            'venue' => 'La Coupole', 'city' => 'Saint-Louis', 'firstDate' => '2027-03-12', 'lastDate' => '2027-03-13', 'period' => '',
            'performances' => [['label' => 'Tout public', 'count' => 1, 'tariff' => 'TP', 'amount' => '5 000'], ['label' => 'Scolaire', 'count' => 1, 'tariff' => 'Scolaire', 'amount' => '4000']],
            'days' => [['label' => 'J-2 Arrivée technique', 'day' => '2027-03-10', 'people' => 2, 'lunches' => 0, 'dinners' => 2, 'nights' => 2],
                ['label' => 'J-1 Arrivée artistes, montage', 'day' => '2027-03-11', 'people' => 7, 'lunches' => 2, 'dinners' => 7, 'nights' => 7],
                ['label' => 'J Représentation 1', 'day' => '2027-03-12', 'people' => 7, 'lunches' => 7, 'dinners' => 7, 'nights' => 7],
                ['label' => 'J Représentation 2', 'day' => '2027-03-13', 'people' => 7, 'lunches' => 7, 'dinners' => 7, 'nights' => 0],
                ['label' => 'Départ', 'day' => '2027-03-14', 'people' => 7, 'lunches' => 0, 'dinners' => 0, 'nights' => 0]],
            'travel' => [['label' => '7 personnes', 'detail' => 'SNCF', 'amount' => '1650'], ['label' => 'Transport décor', 'detail' => '980 km', 'amount' => '1078']],
            'mealRate' => '21,40', 'nightRate' => '0', 'vatRate' => '5.5', 'notes' => 'Merci !'];
        $q = $this->call('PUT', "/api/quotes/$id", $data);
        $t = $q['totals'];
        self::assertEquals([9000, 2, 16, 23, 39, 16, 834.6, 2728, 12562.6, 690.94, 13253.54],
            [$t['cession'], $t['performancesCount'], $t['lunches'], $t['dinners'], $t['meals'], $t['nights'], $t['allowances'], $t['travel'], $t['totalHt'], $t['vat'], $t['totalTtc']]);
        self::assertSame('vendredi 12 et samedi 13 mars 2027', $q['periodLabel']);

        // Statut envoyé : date d'envoi ; PDF
        $q = $this->call('PUT', "/api/quotes/$id/status", ['status' => 'sent']);
        self::assertNotNull($q['sentOn']);
        $this->client->request('GET', "/api/quotes/$id/pdf");
        self::assertSame(200, $this->code());
        self::assertSame('application/pdf', $this->client->getResponse()->headers->get('content-type'));
        if (null !== shell_exec('command -v pdftotext')) {
            $pdf = tempnam(sys_get_temp_dir(), 'p');
            file_put_contents($pdf, $this->client->getInternalResponse()->getContent());
            $text = preg_replace('/\s+/u', ' ', (string) shell_exec('pdftotext '.escapeshellarg($pdf).' -'));
            unlink($pdf);
            foreach (["$yy-01", 'Ville de Saint-Louis', 'Total cession', '9 000,00', '834,60', '13 253,54', 'Bon pour accord'] as $s) {
                self::assertStringContainsString($s, str_replace("\u{202F}", ' ', $text), $s);
            }
        }

        // Nouveau devis du même spectacle : numéro suivant, défraiements repris (jours sans date)
        $q2 = $this->call('POST', "/api/companies/$cid/quotes", ['showId' => $a]);
        self::assertSame("$yy-02", $q2['number']);
        self::assertCount(5, $q2['days']);
        self::assertSame([null, 7], [$q2['days'][1]['day'], $q2['days'][1]['people']]);
        self::assertSame([], $this->call('POST', "/api/companies/$cid/quotes", ['showId' => $b])['days'], 'autre spectacle : grille vide');
        self::assertSame("$yy-04", $this->call('POST', "/api/quotes/$id/duplicate")['number']);
        self::assertCount(4, $this->call('GET', "/api/companies/$cid/quotes")['quotes']);

        // Créer la date : dates nécessaires
        $this->call('POST', "/api/quotes/{$q2['id']}/event");
        self::assertSame(400, $this->code());
        $this->call('PUT', "/api/quotes/$id/status", ['status' => 'accepted']);
        $r = $this->call('POST', "/api/quotes/$id/event");
        $ev = $this->call('GET', "/api/events/{$r['eventId']}");
        self::assertSame(['La Coupole', 'Saint-Louis', '2027-03-12', '2027-03-13', 2, 'confirmed', '2027-03-10', '2027-03-11', '2027-03-14'],
            [$ev['venue'], $ev['city'], $ev['firstDate'], $ev['lastDate'], $ev['performances'], $ev['status'], $ev['techArrival'], $ev['artisticArrival'], $ev['departure']]);
        self::assertEquals([9000, 21.4, 0, 5.5], [$ev['rates']['fee'], $ev['rates']['mealRate'], $ev['rates']['nightRate'], $ev['rates']['vatRate']]);
        $sq = $ev['signedQuote'];
        self::assertEquals(["$yy-01", 1650, 39, 16, 9000, 1078, 12562.6], [$sq['number'], $sq['teamTravel'], $sq['meals'], $sq['nights'], $sq['cession'], $sq['decor'], $sq['totalHt']]);
        self::assertSame("Ville de Saint-Louis à l'attn de Prénom NOM", $sq['organizer']);
        $q = $this->call('GET', "/api/quotes/$id");
        self::assertSame([$r['eventId'], 'Date créée'], [$q['eventId'], $q['statusLabel']]);
        $this->call('POST', "/api/quotes/$id/event");
        self::assertSame(400, $this->code(), 'une seule date par devis');

        // Droits : lecture avec « Voir les montants » ; rédaction avec « Modifier le devis » ; date : aussi « Organiser les dates »
        $this->createUser('lea@test.io', 'lea-password-123');
        $this->grant(['lea@test.io'], ['company.view', 'finance.view'], [$cid]);
        $this->createUser('max@test.io', 'max-password-123');
        $this->grant(['max@test.io'], ['company.view', 'finance.edit'], [$cid]);
        $this->login('lea@test.io', 'lea-password-123');
        self::assertFalse($this->call('GET', "/api/quotes/{$q2['id']}")['canEdit']);
        $this->call('PUT', "/api/quotes/{$q2['id']}", $data);
        self::assertSame(403, $this->code());
        $this->login('max@test.io', 'max-password-123');
        $this->call('PUT', "/api/quotes/{$q2['id']}", $data);
        self::assertSame(200, $this->code());
        $this->call('POST', "/api/quotes/{$q2['id']}/event");
        self::assertSame(403, $this->code());
        $this->call('DELETE', "/api/quotes/{$q2['id']}");
        self::assertSame(200, $this->code());
    }
}
