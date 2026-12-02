<?php

namespace App\Controller;

use App\Entity\Company;
use App\Entity\Quote;
use App\Entity\Show;
use App\Service\Input;
use App\Service\Planning;
use App\Service\QuotePdf;
use App\Service\Quotes;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Devis rédigés (menu Devis) : consultés avec « Voir les montants », rédigés avec « Modifier le devis » ;
 * « Créer la date » demande aussi « Organiser les dates ».
 */
class QuoteController extends ApiController
{
    #[Route('/api/companies/{id<\d+>}/quotes', methods: ['GET'])]
    public function list(int $id, Quotes $quotes): JsonResponse
    {
        $c = $this->company($id, 'finance.view');
        $all = $this->em->getRepository(Quote::class)->findBy(['company' => $c], ['issuedOn' => 'DESC', 'id' => 'DESC']);

        return $this->json(['quotes' => array_map(fn ($q) => $quotes->present($q), $all),
            'shows' => array_values(array_map(fn ($s) => ['id' => $s->id, 'title' => $s->title], $c->shows->toArray()))]);
    }

    /** Nouveau devis : numéro suivant, tarifs de la compagnie ; défraiements repris du dernier devis du spectacle (jours sans date). */
    #[Route('/api/companies/{id<\d+>}/quotes', methods: ['POST'])]
    public function create(int $id, Request $request, Quotes $quotes): JsonResponse
    {
        $c = $this->company($id, 'finance.edit');
        $d = $this->body($request);
        // À partir d'un ancien devis ou d'une date passée
        if ($from = (int) ($d['fromQuoteId'] ?? 0)) {
            $src = $this->quote($from, 'finance.view');
            if ($src->company !== $c) {
                throw new NotFoundHttpException('Devis introuvable');
            }
            return $this->saveNew($quotes->basedOnQuote($src), 'à partir de '.$src->number, $quotes);
        }
        if ($from = (int) ($d['fromEventId'] ?? 0)) {
            $ev = $this->authz->event($this->me(), $this->em->find(\App\Entity\Event::class, $from), 'finance.view');
            if ($ev->show->company !== $c) {
                throw new NotFoundHttpException('Date introuvable');
            }
            return $this->saveNew($quotes->basedOnEvent($ev), 'à partir de la date '.$ev->venue.' ('.$ev->firstDate->format('d/m/Y').')', $quotes);
        }
        $q = new Quote($c);
        $q->show = $this->findShow($c, (int) ($d['showId'] ?? 0)) ?? $c->shows->first() ?: null;
        $q->number = $quotes->nextNumber($c, $q->issuedOn);
        $q->performances = [['label' => 'Représentation', 'count' => 1, 'tariff' => 'TP', 'amount' => 0.0]];
        if ($q->show && ($last = $quotes->lastForShow($c, $q->show->id))) {
            $q->days = array_map(fn ($x) => ['day' => null] + $x, $last->days);
        }
        $this->em->persist($q);
        $this->em->flush();
        $this->audit->log('quote.create', $q->number.' — '.($q->show?->title ?? ''), flush: true);

        return $this->json($quotes->present($q));
    }

    /** Modèles possibles d'un nouveau devis : les devis de la compagnie et ses dates (non annulées) avec un cachet ou un devis initial. */
    #[Route('/api/companies/{id<\d+>}/quote-sources', methods: ['GET'])]
    public function sources(int $id, Quotes $quotes, Planning $planning): JsonResponse
    {
        $c = $this->company($id, 'finance.edit');
        $events = array_filter($planning->companyEvents($c), fn ($e) => (float) $e->fee > 0 || null !== $e->signedQuoteNumber || $e->signedQuoteDetail);
        usort($events, fn ($a, $b) => $b->firstDate <=> $a->firstDate);

        return $this->json([
            'quotes' => array_map(fn ($q) => ['id' => $q->id, 'number' => $q->number, 'showTitle' => $q->show?->title ?? '', 'city' => $q->city, 'venue' => $q->venue,
                'periodLabel' => Quotes::periodLabel($q), 'totalHt' => Quotes::totals($q)['totalHt']],
                $this->em->getRepository(Quote::class)->findBy(['company' => $c], ['issuedOn' => 'DESC', 'id' => 'DESC'])),
            'events' => array_values(array_map(fn ($e) => ['id' => $e->id, 'showTitle' => $e->show->title, 'venue' => $e->venue, 'city' => $e->city,
                'firstDate' => $e->firstDate->format('Y-m-d'), 'fee' => (float) $e->fee, 'signedNumber' => $e->signedQuoteNumber], $events)),
        ]);
    }

    private function saveNew(Quote $q, string $origin, Quotes $quotes): JsonResponse
    {
        $this->em->persist($q);
        $this->em->flush();
        $this->audit->log('quote.create', $q->number.' — '.($q->show?->title ?? '').' ('.$origin.')', flush: true);

        return $this->json($quotes->present($q));
    }

    #[Route('/api/quotes/{id<\d+>}', methods: ['GET'])]
    public function detail(int $id, Quotes $quotes): JsonResponse
    {
        $q = $this->quote($id, 'finance.view');

        return $this->json($quotes->present($q) + ['shows' => array_values(array_map(fn ($s) => ['id' => $s->id, 'title' => $s->title], $q->company->shows->toArray())),
            'canEdit' => $this->authz->can($this->me(), 'finance.edit', $q->company), 'canCreateEvent' => $this->authz->can($this->me(), 'events.edit', $q->company)]);
    }

    #[Route('/api/quotes/{id<\d+>}', methods: ['PUT'])]
    public function update(int $id, Request $request, Quotes $quotes): JsonResponse
    {
        $q = $this->quote($id, 'finance.edit');
        $d = $this->body($request);
        $q->number = Input::str($d, 'number', 40) ?: $q->number;
        $q->show = $this->findShow($q->company, (int) ($d['showId'] ?? 0)) ?? throw new BadRequestHttpException('Spectacle à choisir');
        $q->issuedOn = Input::date($d, 'issuedOn') ?? $q->issuedOn;
        $q->validUntil = Input::date($d, 'validUntil');
        $q->organizer = mb_substr(Input::text($d, 'organizer'), 0, 1000);
        $q->venue = Input::str($d, 'venue', 255);
        $q->city = Input::str($d, 'city', 120);
        $q->firstDate = Input::date($d, 'firstDate');
        $q->lastDate = $q->firstDate ? (Input::date($d, 'lastDate') ?? $q->firstDate) : null;
        if ($q->firstDate && $q->lastDate < $q->firstDate) {
            throw new BadRequestHttpException('La dernière représentation est avant la première.');
        }
        $q->period = Input::str($d, 'period', 120);
        $money = fn (array $a, string $k) => round(max(-10000000, min(10000000, Input::float($a, $k))), 2);
        $count = fn (array $a, string $k) => max(0, min(10000, Input::int($a, $k)));
        $rows = fn (string $k) => array_slice(array_values(array_filter(is_array($d[$k] ?? null) ? $d[$k] : [], 'is_array')), 0, 60);
        $q->performances = array_map(fn ($l) => ['label' => Input::str($l, 'label', 120), 'count' => $count($l, 'count'), 'tariff' => Input::str($l, 'tariff', 40), 'amount' => $money($l, 'amount')], $rows('performances'));
        $q->days = array_map(fn ($l) => ['label' => Input::str($l, 'label', 120), 'day' => Input::date($l, 'day')?->format('Y-m-d'), 'people' => $count($l, 'people'),
            'lunches' => $count($l, 'lunches'), 'dinners' => $count($l, 'dinners'), 'nights' => $count($l, 'nights')], $rows('days'));
        $q->travel = array_map(fn ($l) => ['label' => Input::str($l, 'label', 120), 'detail' => Input::str($l, 'detail', 255), 'amount' => $money($l, 'amount')], $rows('travel'));
        foreach (['mealRate', 'nightRate', 'vatRate'] as $f) {
            $v = Input::float($d, $f);
            if ($v < 0 || ('vatRate' === $f && $v > 100)) {
                throw new BadRequestHttpException('Tarif invalide.');
            }
            $q->$f = number_format($v, 2, '.', '');
        }
        $q->notes = mb_substr(Input::text($d, 'notes'), 0, 2000);
        $this->em->flush();

        return $this->detail($id, $quotes);
    }

    /** Statut : brouillon, envoyé (date d'envoi), accepté, refusé. */
    #[Route('/api/quotes/{id<\d+>}/status', methods: ['PUT'])]
    public function status(int $id, Request $request, Quotes $quotes): JsonResponse
    {
        $q = $this->quote($id, 'finance.edit');
        $status = (string) ($this->body($request)['status'] ?? '');
        if (!isset(Quote::STATUSES[$status])) {
            throw new BadRequestHttpException('Statut inconnu');
        }
        $q->status = $status;
        'sent' === $status && $q->sentOn ??= new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris'));
        $this->audit->log('quote.status', $q->number, ['statut' => Quote::STATUSES[$status]], flush: true);

        return $this->detail($id, $quotes);
    }

    #[Route('/api/quotes/{id<\d+>}/duplicate', methods: ['POST'])]
    public function duplicate(int $id, Quotes $quotes): JsonResponse
    {
        $src = $this->quote($id, 'finance.edit');
        $q = new Quote($src->company);
        foreach (['show', 'organizer', 'venue', 'city', 'firstDate', 'lastDate', 'period', 'performances', 'days', 'travel', 'mealRate', 'nightRate', 'vatRate', 'notes'] as $f) {
            $q->$f = $src->$f;
        }
        $q->number = $quotes->nextNumber($src->company, $q->issuedOn);
        $this->em->persist($q);
        $this->em->flush();
        $this->audit->log('quote.create', $q->number.' (copie de '.$src->number.')', flush: true);

        return $this->json($quotes->present($q));
    }

    #[Route('/api/quotes/{id<\d+>}', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        $q = $this->quote($id, 'finance.edit');
        $this->audit->log('quote.delete', $q->number);
        $this->em->remove($q);
        $this->em->flush();

        return $this->json(['ok' => true]);
    }

    #[Route('/api/quotes/{id<\d+>}/pdf', methods: ['GET'])]
    public function pdf(int $id, Request $request, QuotePdf $pdf): Response
    {
        $q = $this->quote($id, 'finance.view');
        $name = str_replace([' ', '/', '\''], ['_', '-', ''], 'Devis_'.$q->number.'_'.($q->show?->title ?? '').'_'.($q->city ?: $q->venue)).'.pdf';

        return new Response($pdf->render($q), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition($request->query->get('download') ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE,
                $name, preg_replace('/[^\x20-\x7E]/', '', $name) ?: 'devis.pdf')]);
    }

    /** Créer la date : demande les dates des représentations ; une seule date par devis. */
    #[Route('/api/quotes/{id<\d+>}/event', methods: ['POST'])]
    public function createEvent(int $id, Quotes $quotes): JsonResponse
    {
        $q = $this->quote($id, 'finance.edit');
        $this->authz->company($this->me(), $q->company, 'events.edit');
        if ($q->event) {
            throw new BadRequestHttpException('La date de ce devis est déjà créée.');
        }
        if (!$q->show || !$q->firstDate) {
            throw new BadRequestHttpException('Indiquez le spectacle et la date de la première représentation pour créer la date.');
        }
        $ev = $quotes->createEvent($q);
        $this->em->flush();
        $this->audit->log('quote.event', $q->number, ['date' => $ev->show->title.' — '.$ev->venue], flush: true);

        return $this->json(['eventId' => $ev->id]);
    }

    private function quote(int $id, string $perm): Quote
    {
        $q = $this->em->find(Quote::class, $id) ?? throw new NotFoundHttpException('Devis introuvable');
        $this->authz->company($this->me(), $q->company, $perm);

        return $q;
    }

    private function findShow(Company $c, int $id): ?Show
    {
        return $c->shows->findFirst(fn ($k, $s) => $s->id === $id);
    }
}
