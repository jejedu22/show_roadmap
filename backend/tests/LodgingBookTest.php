<?php

namespace App\Tests;

use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Carnet d'hébergements (choix dans l'équipe d'une date, copié dans la date) et personnes autonomes pour l'hébergement
 * (sans chambre, nuits non comptées au devis).
 */
class LodgingBookTest extends ApiTestCase
{
    public function testBookAndSelfLodged(): void
    {
        $this->login();
        [$cid, [$show]] = $this->buildCompany();
        $ev = $this->call('POST', "/api/shows/$show/events", ['venue' => 'Salle', 'city' => 'Saint-Louis', 'firstDate' => '2027-01-19', 'lastDate' => '2027-01-20']);
        $id = $ev['id'];
        $ev = $this->call('POST', "/api/events/$id/participations", ['personIds' => array_column($ev['availablePeople'], 'id')]);
        $this->call('PUT', "/api/events/$id/rates", ['nightRate' => '50', 'fee' => '1000']);
        [$anna, $luc] = [$ev['participations'][0]['id'], $ev['participations'][1]['id']];
        $nights = count(array_filter($ev['participations'][0]['days'], fn ($d) => $d['night']));
        self::assertGreaterThan(0, $nights);

        // Carnet : ajout, même hôtel dans la même ville mis à jour plutôt qu'en double, site web contrôlé
        $book = $this->call('POST', '/api/admin/lodging-book', ['name' => 'Hôtel du Rhin', 'city' => 'Saint-Louis', 'address' => '3 rue du Rhin', 'phone' => '03 89 00 00 00']);
        $book = $this->call('POST', '/api/admin/lodging-book', ['name' => 'hotel du rhin', 'city' => 'SAINT-LOUIS', 'address' => '3 rue du Rhin', 'phone' => '03 89 11 11 11', 'website' => 'https://rhin.test']);
        self::assertCount(1, $book);
        self::assertSame('03 89 11 11 11', $book[0]['phone']);
        $this->call('POST', '/api/admin/lodging-book', ['name' => 'Gîte', 'website' => 'javascript:alert(1)']);
        self::assertSame(400, $this->code());
        $this->call('POST', '/api/admin/lodging-book', ['name' => 'Appart Ibis', 'city' => 'Beauvais']);
        $bookId = $book[0]['id'];

        // Choix dans l'équipe : copié dans la date (avec la ville), puis réutilisé pour la seconde personne
        $row = fn (int $pid, string $lodging, string $note = '') => ['id' => $pid, 'role' => '', 'roomType' => 'single', 'lodgingId' => $lodging, 'lodgingNote' => $note];
        $ev = $this->call('PUT', "/api/events/$id/participations", ['participations' => [$row($anna, "book:$bookId"), $row($luc, "book:$bookId")]]);
        self::assertCount(1, $ev['lodgings']);
        self::assertSame(['hotel du rhin', '3 rue du Rhin, SAINT-LOUIS', 'https://rhin.test'], [$ev['lodgings'][0]['name'], $ev['lodgings'][0]['address'], $ev['lodgings'][0]['website']]);
        self::assertSame([$ev['lodgings'][0]['id'], $ev['lodgings'][0]['id']], array_column($ev['participations'], 'lodgingId'));
        self::assertSame(2 * $nights, $ev['quote']['nightsCount']);

        // Modifier le carnet ne change pas la date
        $this->call('PUT', "/api/admin/lodging-book/$bookId", ['name' => 'Hôtel du Rhin', 'city' => 'Saint-Louis', 'phone' => '00']);
        self::assertSame('03 89 11 11 11', $this->call('GET', "/api/events/$id")['lodgings'][0]['phone']);

        // Luc autonome : plus de chambre ni de nuitées comptées ; l'étape Séjour reste faite
        $ev = $this->call('PUT', "/api/events/$id/participations", ['participations' => [$row($anna, (string) $ev['lodgings'][0]['id']), $row($luc, 'self', 'chez sa famille')]]);
        $l = array_column($ev['participations'], null, 'id')[$luc];
        self::assertSame([true, 'chez sa famille', null], [$l['selfLodged'], $l['lodgingNote'], $l['lodgingId']]);
        self::assertSame([$nights, $nights], [$ev['quote']['nightsCount'], $ev['quote']['personNightsCount']]);
        self::assertSame(0, array_column($ev['personCosts'], null, 'participationId')[$luc]['nights']);
        $stay = array_column($ev['readiness']['steps'], null, 'key')['stay'];
        self::assertTrue($stay['done']);
        self::assertStringContainsString('1 autonome', $stay['detail']);
        self::assertNotContains('stay', array_column($ev['readiness']['todo'], 'step'));

        // Autonome dans une chambre double : la chambre n'est pas partagée
        $ev = $this->call('PUT', "/api/events/$id/participations", ['participations' => [
            ['roomType' => 'double', 'roomWith' => [$luc]] + $row($anna, (string) $ev['lodgings'][0]['id']), ['roomType' => 'double', 'roomWith' => [$anna]] + $row($luc, 'self')]]);
        self::assertSame([[], []], array_column($ev['participations'], 'roomWith'));
        self::assertSame($nights, $ev['quote']['nightsCount']);

        // Tout le monde autonome, sans hébergement : séjour fait quand même
        $ev = $this->call('PUT', "/api/events/$id/participations", ['participations' => [$row($anna, 'self'), $row($luc, 'self', 'chez sa famille')]]);
        $this->call('DELETE', "/api/events/$id/items/lodging/{$ev['lodgings'][0]['id']}");
        $ev = $this->call('GET', "/api/events/$id");
        self::assertTrue(array_column($ev['readiness']['steps'], null, 'key')['stay']['done']);
        self::assertSame(0, $ev['quote']['nightsCount']);

        // PDF : rooming-list et feuille de route ; Excel : aucune chambre, nuitées à 0 dans Défraiements
        foreach (['rooming', 'roadmap'] as $doc) {
            $this->client->request('GET', "/api/events/$id/pdf/$doc");
            self::assertSame(200, $this->code());
        }
        $ev = $this->call('PUT', "/api/events/$id/participations", ['participations' => [$row($anna, ''), $row($luc, 'self', 'chez sa famille')]]);
        $this->client->request('GET', "/api/events/$id/export.xlsx");
        $file = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($file, $this->client->getInternalResponse()->getContent());
        $book = IOFactory::load($file);
        unlink($file);
        self::assertStringContainsString('MARTIN Luc (chez sa famille)', (string) $book->getSheetByName('Rooming')->getCell('A3')->getValue());
        $names = array_column($book->getSheetByName('Rooming')->toArray(null, true, false), 0);
        self::assertNotContains('MARTIN Luc', $names);
        $ws = $book->getSheetByName('Défraiements');
        foreach ($ws->getRowIterator() as $r) {
            if ('MARTIN Luc (autonome)' === $ws->getCell('A'.$r->getRowIndex())->getValue()) {
                $found = $r->getRowIndex();
            }
        }
        self::assertSame(0, (int) $ws->getCell('B'.$found)->getValue());

        // Droits : lecture du carnet pour tous, modification avec « Gérer les listes »
        $this->createUser('lea@test.io', 'lea-password-123');
        $this->grant(['lea@test.io'], ['company.view', 'events.edit'], [$cid]);
        $this->login('lea@test.io', 'lea-password-123');
        self::assertCount(2, $this->call('GET', '/api/lodging-book'));
        $this->call('POST', '/api/admin/lodging-book', ['name' => 'X']);
        self::assertSame(403, $this->code());
        $this->call('DELETE', "/api/admin/lodging-book/$bookId");
        self::assertSame(403, $this->code());
        // … mais choisir dans le carnet pour une date suffit d'« Organiser les dates »
        $ev = $this->call('PUT', "/api/events/$id/participations", ['participations' => [$row($anna, "book:$bookId")]]);
        self::assertSame('Hôtel du Rhin', $ev['lodgings'][0]['name']);
    }
}
