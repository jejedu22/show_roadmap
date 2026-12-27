<?php

namespace App\Tests;

use PhpOffice\PhpSpreadsheet\IOFactory;

/** Arrivées et départs (transferts) : arrivée du dernier trajet aller, départ du premier trajet retour, en Excel et en PDF. */
class TransfersTest extends ApiTestCase
{
    public function testArrivalsAndDepartures(): void
    {
        $this->login();
        [$cid, [$show]] = $this->buildCompany();
        $ev = $this->call('POST', "/api/shows/$show/events", ['venue' => 'Salle', 'firstDate' => '2027-01-19', 'lastDate' => '2027-01-20']);
        $id = $ev['id'];
        $ev = $this->call('POST', "/api/events/$id/participations", ['personIds' => array_column($ev['availablePeople'], 'id')]);
        $pid = array_column(array_map(fn ($p) => ['n' => $p['person']['firstName'], 'id' => $p['id']], $ev['participations']), 'id', 'n');
        $leg = fn ($p, $dir, $day, $o, $d, $dep, $arr, $mode = 'Train', $ref = '', $num = '') => $this->call('POST', "/api/events/$id/items/leg",
            ['participationId' => $p, 'direction' => $dir, 'day' => $day, 'origin' => $o, 'destination' => $d, 'depTime' => $dep, 'arrTime' => $arr, 'mode' => $mode, 'reference' => $ref, 'trainNumber' => $num]);
        // Luc : correspondance à l'aller (arrivée = 2e trajet), deux trajets au retour (départ = 1er)
        $leg($pid['Luc'], 'outbound', '2027-01-18', 'Lille', 'Paris', '7h00', '8h05');
        $ev = $leg($pid['Luc'], 'outbound', '2027-01-18', 'Paris', 'Beauvais', '9h10', '10h25', 'TGV INOUI', 'ABC123', '8612');
        self::assertContains('8612', array_column(array_merge(...array_column($ev['participations'], 'legs')), 'trainNumber'));
        $leg($pid['Luc'], 'return', '2027-01-21', 'Paris', 'Lille', '20h46', '21h48');
        $leg($pid['Luc'], 'return', '2027-01-21', 'Beauvais', 'Paris', '18h35', '19h50', 'TER', 'XYZ789', '847123');
        // Anna : arrive la veille, pas de retour
        $leg($pid['Anna'], 'outbound', '2027-01-17', 'Lyon', 'Beauvais', '13h00', '17h30');

        $this->client->request('GET', "/api/events/$id/transfers.xlsx");
        self::assertSame(200, $this->code());
        $file = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($file, $this->client->getInternalResponse()->getContent());
        $rows = IOFactory::load($file)->getSheetByName('Arrivées et départs')->toArray(null, true, false);
        unlink($file);
        $data = array_values(array_filter($rows, fn ($r) => in_array($r[0], ['DURAND Anna', 'MARTIN Luc'], true)));
        self::assertSame(['DURAND Anna', 'MARTIN Luc'], array_column($data, 0), 'dans l\'ordre des arrivées');
        // Nom, Fonction, Téléphone, Arrivée le, Heure, Lieu, Départ le, Heure, Lieu (sans colonnes Transport)
        self::assertSame(['17h30', 'Beauvais'], [$data[0][4], $data[0][5]]);
        self::assertSame('Retour à réserver', $data[0][8]);
        self::assertSame(['10h25', 'Beauvais', '18h35', 'Beauvais'], [$data[1][4], $data[1][5], $data[1][7], $data[1][8]]);
        self::assertNotContains('Transport (aller)', array_merge(...$rows));
        self::assertSame('Téléphone', array_values(array_filter($rows, fn ($r) => 'Nom' === $r[0]))[0][2]);

        // PDF : mode et numéro du train, jamais la référence du dossier ; feuille de route : jamais le numéro du train
        if (null === shell_exec('command -v pdftotext')) {
            self::markTestIncomplete('pdftotext absent');
        }
        $text = function (string $doc) use ($id): string {
            $this->client->request('GET', "/api/events/$id/pdf/$doc");
            $pdf = tempnam(sys_get_temp_dir(), 'p');
            file_put_contents($pdf, $this->client->getInternalResponse()->getContent());
            $t = (string) shell_exec('pdftotext -layout '.escapeshellarg($pdf).' -');
            unlink($pdf);

            return preg_replace('/\s+/u', ' ', $t);
        };
        $t = $text('transfers');
        self::assertStringContainsString('TGV INOUI 8612', $t);
        self::assertStringContainsString('TER 847123', $t);
        self::assertStringNotContainsString('ABC123', $t);
        self::assertStringNotContainsString('XYZ789', $t);
        $r = $text('roadmap');
        self::assertStringNotContainsString('8612', $r);
        self::assertStringNotContainsString('847123', $r);

        // Aussi dans l'export complet ; PDF disponible avec le simple droit de consultation, sans les téléphones
        $this->client->request('GET', "/api/events/$id/export.xlsx");
        $file = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($file, $this->client->getInternalResponse()->getContent());
        self::assertNotNull(IOFactory::load($file)->getSheetByName('Arrivées et départs'));
        unlink($file);
        $this->createUser('lea@test.io', 'lea-password-123');
        $this->grant(['lea@test.io'], ['company.view'], [$cid]);
        $this->login('lea@test.io', 'lea-password-123');
        $this->client->request('GET', "/api/events/$id/pdf/transfers");
        self::assertSame(200, $this->code());
        self::assertSame('application/pdf', $this->client->getResponse()->headers->get('content-type'));
        // PDF en paysage : MediaBox A4 plus large que haute
        preg_match('#/MediaBox\s*\[\s*0\.?0*\s+0\.?0*\s+([\d.]+)\s+([\d.]+)#', (string) $this->client->getInternalResponse()->getContent(), $box);
        self::assertGreaterThan((float) $box[2], (float) $box[1], 'paysage');
        $this->client->request('GET', "/api/events/$id/transfers.xlsx");
        $file = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($file, $this->client->getInternalResponse()->getContent());
        $rows = IOFactory::load($file)->getSheetByName('Arrivées et départs')->toArray(null, true, false);
        unlink($file);
        self::assertSame('Arrivée le', array_values(array_filter($rows, fn ($r) => 'Nom' === $r[0]))[0][2], 'pas de colonne Téléphone sans le droit');
    }
}
