<?php

namespace App\Service;

use App\Entity\Quote;
use Dompdf\Dompdf;
use Dompdf\Options;
use Twig\Environment;

/** PDF d'un devis rédigé (menu Devis), à envoyer à l'organisateur : même présentation que les autres documents de la compagnie. */
class QuotePdf
{
    public function __construct(private Environment $twig, private Quotes $quotes, private Themes $themes, private CompanyLogos $logos)
    {
    }

    public function render(Quote $q): string
    {
        $data = $this->quotes->present($q);
        $html = $this->twig->render('pdf/quote_doc.html.twig', [
            'q' => $data,
            // Bandeau commun des documents (layout) : spectacle, lieu, compagnie
            'ev' => ['showTitle' => $data['showTitle'], 'venue' => $q->venue, 'city' => $q->city, 'companyName' => $q->company->name],
            'title' => 'Devis n° '.$q->number,
            'theme' => Themes::forTemplates($this->themes->colorsFor($q->company)),
            'logo' => $this->logos->forPdf($q->company),
            'generatedAt' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->format('d/m/Y à H:i'),
        ]);
        $pdf = new Dompdf((new Options())->setDefaultFont('DejaVu Sans')->setIsRemoteEnabled(false)->setIsPhpEnabled(false)->setIsJavascriptEnabled(false));
        $pdf->loadHtml($html, 'UTF-8');
        $pdf->setPaper('A4', 'portrait');
        $pdf->addInfo('Title', 'Devis '.$q->number.' — '.$data['showTitle']);
        $pdf->render();
        $canvas = $pdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 70, $canvas->get_height() - 28, '{PAGE_NUM} / {PAGE_COUNT}', $pdf->getFontMetrics()->getFont('DejaVu Sans', 'bold'), 8, [0.36, 0.18, 1]);

        return (string) $pdf->output();
    }
}
