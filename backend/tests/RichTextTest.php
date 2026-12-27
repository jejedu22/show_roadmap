<?php

namespace App\Tests;

use App\Service\RichText;

/** Blocs mis en forme de la feuille de route : seules les mises en forme prévues passent ; texte brut tiré du HTML. */
class RichTextTest extends ApiTestCase
{
    public function testSanitize(): void
    {
        self::assertSame('<p><strong>Wifi</strong> : <em>code</em> <u>1234</u></p>', RichText::sanitize('<div><b>Wifi</b> : <i>code</i> <u>1234</u></div>'));
        self::assertSame('<p>Salut alert(1)</p>', RichText::sanitize('<p onclick="x()">Salut <script>steal()</script>alert(1)</p>'));
        self::assertSame('<p><span class="c-red hl-yellow">Rouge</span> lien</p>', RichText::sanitize('<p><span class="c-red hl-yellow evil" style="position:fixed">Rouge</span> <a href="javascript:x">lien</a></p>'));
        self::assertSame('<p>sans classe</p>', RichText::sanitize('<p><span class="inconnue">sans classe</span></p>'));
        self::assertSame('<ul><li>Midi</li><li>Soir</li></ul>', RichText::sanitize('<ul><li>Midi</li><li style="color:red">Soir</li></ul>'));
        self::assertSame('<p><span class="f-mono s-large">abc</span></p>', RichText::sanitize('<p><span class="f-serif f-mono s-large">abc</span></p>'), 'une classe par famille');
        self::assertSame('', RichText::sanitize('<p><br></p><img src=x onerror=alert(1)>'));
        self::assertSame('<p>Entrée <strong>code</strong>.</p><p>Parking</p>', RichText::sanitize('Entrée <b>code</b>.<p>Parking</p>'), 'première ligne hors paragraphe');
        self::assertSame('<p>Ligne 1<br>Ligne 2</p><p>&lt;b&gt;texte&lt;/b&gt;</p>', RichText::fromText("Ligne 1\nLigne 2\n\n<b>texte</b>"));
        self::assertSame("Wifi : code 1234\n• Midi\n• Soir", RichText::toText('<p>Wifi : <strong>code</strong> 1234</p><ul><li>Midi</li><li>Soir</li></ul>'));
    }

    public function testSectionWithFormatting(): void
    {
        $this->login();
        [, [$show]] = $this->buildCompany();
        $id = $this->call('POST', "/api/shows/$show/events", ['venue' => 'Salle', 'firstDate' => '2027-01-19'])['id'];

        // Bloc en texte brut (import, ancien bloc) : HTML équivalent proposé, affiché comme avant
        $ev = $this->call('POST', "/api/events/$id/items/section", ['title' => 'WIFI', 'body' => "Réseau : Théâtre\nCode : <1234>", 'position' => 10]);
        self::assertSame([false, '<p>Réseau : Théâtre<br>Code : &lt;1234&gt;</p>'], [$ev['sections'][0]['rich'], $ev['sections'][0]['html']]);

        // Bloc mis en forme : filtré, texte brut tenu à jour
        $sid = $ev['sections'][0]['id'];
        $ev = $this->call('PUT', "/api/events/$id/items/section/$sid", ['title' => 'WIFI', 'position' => 10,
            'html' => '<p>Réseau : <b>Théâtre</b></p><p><span class="hl-yellow">Code : 1234</span><script>x</script></p><ul><li>Loges</li></ul>']);
        $s = $ev['sections'][0];
        self::assertTrue($s['rich']);
        self::assertSame('<p>Réseau : <strong>Théâtre</strong></p><p><span class="hl-yellow">Code : 1234</span></p><ul><li>Loges</li></ul>', $s['html']);
        self::assertSame("Réseau : Théâtre\nCode : 1234\n• Loges", $s['body']);

        $this->client->request('GET', "/api/events/$id/pdf/roadmap");
        self::assertSame(200, $this->code());
        if (null !== shell_exec('command -v pdftotext')) {
            $pdf = tempnam(sys_get_temp_dir(), 'p');
            file_put_contents($pdf, $this->client->getInternalResponse()->getContent());
            $text = (string) shell_exec('pdftotext '.escapeshellarg($pdf).' -');
            unlink($pdf);
            self::assertStringContainsString('Code : 1234', $text);
            self::assertStringNotContainsString('<span', $text);
        }

        // Contenu vidé : bloc sans mise en forme
        $ev = $this->call('PUT', "/api/events/$id/items/section/$sid", ['title' => 'WIFI', 'position' => 10, 'html' => '<p><br></p>']);
        self::assertSame([false, ''], [$ev['sections'][0]['rich'], $ev['sections'][0]['body']]);
    }
}
