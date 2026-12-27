<?php

namespace App\Tests;

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/** Suivi des cessions : cachets des dates par mois et par année, par spectacle ; options signalées, dates annulées exclues ; Excel en formules. */
class CessionsTest extends ApiTestCase
{
    private function book(string $url): Spreadsheet
    {
        $this->client->request('GET', $url);
        self::assertSame(200, $this->code(), $url);
        $file = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($file, $this->client->getInternalResponse()->getContent());
        $book = IOFactory::load($file);
        unlink($file);

        return $book;
    }

    /** Valeur calculée de la colonne $col sur la ligne dont la colonne A vaut $label */
    private static function at(Spreadsheet $b, string $sheet, string $label, string $col): float
    {
        $ws = $b->getSheetByName($sheet);
        foreach ($ws->getRowIterator() as $r) {
            if ($label === (string) $ws->getCell('A'.$r->getRowIndex())->getValue()) {
                return (float) $ws->getCell($col.$r->getRowIndex())->getCalculatedValue();
            }
        }
        self::fail("« $label » absent de $sheet");
    }

    public function testCessions(): void
    {
        $this->login();
        [$cid, [$a, $b]] = $this->buildCompany();
        $date = function (int $show, string $first, string $fee, string $status = 'confirmed', string $last = '') {
            $ev = $this->call('POST', "/api/shows/$show/events", ['venue' => "Salle $first", 'firstDate' => $first, 'lastDate' => $last ?: $first]);
            $this->call('PUT', "/api/events/{$ev['id']}/rates", ['fee' => $fee, 'vatRate' => '5.5']);
            'confirmed' !== $status && $this->call('PUT', "/api/events/{$ev['id']}", ['status' => $status] + $ev);

            return $ev['id'];
        };
        $date($a, '2026-03-10', '9000');
        $date($a, '2026-03-28', '4500', 'confirmed', '2026-04-02'); // à cheval : compté en mars
        $date($b, '2026-03-15', '6000', 'option');
        $date($b, '2026-11-05', '5000');
        $date($a, '2027-01-12', '8000');
        $date($a, '2026-05-01', '7000', 'cancelled');

        $r = $this->call('GET', "/api/companies/$cid/cessions");
        self::assertCount(5, $r['rows'], 'date annulée exclue');
        self::assertCount(2, $r['shows']);
        $opt = array_values(array_filter($r['rows'], fn ($x) => 'option' === $x['status']))[0];
        self::assertEquals([6000, 6330], [$opt['fee'], $opt['feeTtc']]);

        // Excel : par mois (une colonne par spectacle + total), par année, détail ; totaux en formules
        $x = $this->book("/api/companies/$cid/cessions.xlsx?year=2026");
        self::assertSame(['Par mois 2026', 'Par année', 'Détail'], $x->getSheetNames());
        self::assertEquals([13500, 6000, 19500], [self::at($x, 'Par mois 2026', 'Mars', 'B'), self::at($x, 'Par mois 2026', 'Mars', 'C'), self::at($x, 'Par mois 2026', 'Mars', 'D')]);
        self::assertEquals(24500, self::at($x, 'Par mois 2026', 'Total 2026', 'D'));
        self::assertStringStartsWith('=SUM(', (string) $x->getSheetByName('Par mois 2026')->getCell('B'.(self::row($x, 'Par mois 2026', 'Mars')))->getValue());
        self::assertEquals([24500, 8000, 32500], [self::at($x, 'Par année', '2026', 'D'), self::at($x, 'Par année', '2027', 'D'), self::at($x, 'Par année', 'Total', 'D')]);

        // Sans les options, un seul spectacle, TTC
        $x = $this->book("/api/companies/$cid/cessions.xlsx?year=2026&options=0");
        self::assertEquals(18500, self::at($x, 'Par mois 2026', 'Total 2026', 'D'));
        $x = $this->book("/api/companies/$cid/cessions.xlsx?year=2026&show=$b&ttc=1");
        self::assertEquals([6330, 11605], [self::at($x, 'Par mois 2026', 'Mars', 'B'), self::at($x, 'Par mois 2026', 'Total 2026', 'B')]);
        self::assertSame('Mois', (string) $x->getSheetByName('Par mois 2026')->getCell('A4')->getValue());
        self::assertNotSame('Total', (string) $x->getSheetByName('Par mois 2026')->getCell('C4')->getValue(), 'pas de colonne Total pour un spectacle');

        // Droit « Voir les montants » nécessaire
        $this->createUser('lea@test.io', 'lea-password-123');
        $this->grant(['lea@test.io'], ['company.view'], [$cid]);
        $this->login('lea@test.io', 'lea-password-123');
        $this->call('GET', "/api/companies/$cid/cessions");
        self::assertSame(403, $this->code());
        $this->client->request('GET', "/api/companies/$cid/cessions.xlsx");
        self::assertSame(403, $this->code());
    }

    private static function row(Spreadsheet $b, string $sheet, string $label): int
    {
        $ws = $b->getSheetByName($sheet);
        foreach ($ws->getRowIterator() as $r) {
            if ($label === (string) $ws->getCell('A'.$r->getRowIndex())->getValue()) {
                return $r->getRowIndex();
            }
        }

        return 0;
    }
}
