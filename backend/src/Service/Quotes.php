<?php

namespace App\Service;

use App\Entity\Company;
use App\Entity\Event;
use App\Entity\Quote;
use App\Service\Import\Sheet;
use Doctrine\ORM\EntityManagerInterface;

/** Devis rédigés : totaux, numérotation, présentation, et création de la date correspondante. */
class Quotes
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    /**
     * Cession (somme des représentations), défraiements (repas midi + soir au tarif repas, nuitées « hôtel + pdéj. » au tarif
     * nuitée, 0 = pris en charge), déplacements, HT, TVA, TTC.
     *
     * @return array<string, float|int>
     */
    public static function totals(Quote $q): array
    {
        $r = fn (float $x) => round($x, 2);
        $cession = array_sum(array_map(fn ($l) => (float) $l['amount'], $q->performances));
        [$lunches, $dinners, $nights] = [array_sum(array_column($q->days, 'lunches')), array_sum(array_column($q->days, 'dinners')), array_sum(array_column($q->days, 'nights'))];
        $meals = ($lunches + $dinners) * (float) $q->mealRate;
        $lodging = $nights * (float) $q->nightRate;
        $travel = array_sum(array_map(fn ($l) => (float) $l['amount'], $q->travel));
        $ht = $cession + $meals + $lodging + $travel;
        $vat = $r($ht * (float) $q->vatRate / 100);

        return ['cession' => $r($cession), 'performancesCount' => array_sum(array_column($q->performances, 'count')),
            'lunches' => $lunches, 'dinners' => $dinners, 'meals' => $lunches + $dinners, 'nights' => $nights,
            'mealsAmount' => $r($meals), 'lodgingAmount' => $r($lodging), 'allowances' => $r($meals + $lodging),
            'travel' => $r($travel), 'totalHt' => $r($ht), 'vat' => $vat, 'totalTtc' => $r($ht + $vat)];
    }

    /** Prochain numéro « AA-NN » de la compagnie pour l'année du devis (le plus grand NN de l'année + 1). */
    public function nextNumber(Company $c, ?\DateTimeImmutable $on = null): string
    {
        $yy = ($on ?? new \DateTimeImmutable())->format('y');
        $max = 0;
        foreach ($this->em->getRepository(Quote::class)->findBy(['company' => $c]) as $q) {
            if (preg_match('/^'.$yy.'-(\d+)/', $q->number, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }

        return sprintf('%s-%02d', $yy, $max + 1);
    }

    /** Dernier devis du spectacle (pour reprendre sa grille de défraiements) */
    public function lastForShow(Company $c, int $showId, ?int $except = null): ?Quote
    {
        $all = array_filter($this->em->getRepository(Quote::class)->findBy(['company' => $c], ['createdAt' => 'DESC', 'id' => 'DESC']),
            fn ($q) => $q->show?->id === $showId && $q->id !== $except && $q->days);

        return array_values($all)[0] ?? null;
    }

    /**
     * Nouveau devis à partir d'un devis existant : même contenu (spectacle, organisateur, lieu, représentations, défraiements,
     * déplacements, mentions), sans les dates (jours à re-dater), avec les tarifs actuels de la compagnie et un nouveau numéro.
     */
    public function basedOnQuote(Quote $src): Quote
    {
        $q = new Quote($src->company);
        foreach (['show', 'organizer', 'venue', 'city', 'performances', 'travel', 'notes'] as $f) {
            $q->$f = $src->$f;
        }
        $q->days = array_map(fn ($d) => ['day' => null] + $d, $src->days);
        $q->number = $this->nextNumber($src->company, $q->issuedOn);

        return $q;
    }

    /**
     * Nouveau devis à partir d'une date passée (y compris celles venues des anciens devis importés) : spectacle, lieu,
     * organisateur et déplacements de son devis initial (sinon le réalisé), cachet, et défraiements jour par jour d'après
     * la présence de l'équipe (J-2…, J Représentation…, Départ) ; sans dates, aux tarifs actuels de la compagnie.
     */
    public function basedOnEvent(Event $ev): Quote
    {
        $c = $ev->show->company;
        $q = new Quote($c);
        [$q->show, $q->venue, $q->city] = [$ev->show, $ev->venue, $ev->city];
        $d = (array) $ev->signedQuoteDetail;
        $q->organizer = (string) ($d['organizer'] ?? '');
        $q->performances = [['label' => 'Représentation', 'count' => $ev->performances, 'tariff' => 'TP', 'amount' => round((float) $ev->fee, 2)]];

        $first = $ev->firstDate->format('Y-m-d');
        $last = $ev->lastDate->format('Y-m-d');
        foreach ($ev->spanDates() as $day) {
            $iso = $day->format('Y-m-d');
            [$people, $lunches, $dinners, $nights] = [0, 0, 0, 0];
            foreach ($ev->participations as $p) {
                $x = $p->day($day);
                if (!$x || !($x->night || $x->meals)) {
                    continue;
                }
                ++$people;
                $nights += $p->selfLodged ? 0 : $x->night;
                if ($x->meals >= 2) {
                    [$lunches, $dinners] = [$lunches + 1, $dinners + 1];
                } elseif (1 === $x->meals) {
                    $iso > $last ? ++$lunches : ++$dinners; // jour du départ : déjeuner ; arrivée ou représentation : dîner
                }
            }
            if (!$people) {
                continue;
            }
            // Intitulés relatifs à la première représentation (« Dater les jours » les relit) : J-2 Arrivée, J Représentation, J+1, J+2 Départ
            $gap = (int) $day->diff($ev->firstDate)->days;
            $label = match (true) {
                $iso < $first => 'J-'.$gap.' Arrivée',
                $iso === $first => 'J Représentation',
                $iso <= $last => 'J+'.$gap,
                default => 'J+'.$gap.' Départ',
            };
            $q->days[] = ['label' => $label, 'day' => null, 'people' => $people, 'lunches' => $lunches, 'dinners' => $dinners, 'nights' => $nights];
        }

        if (!empty($d['lines']) || !empty($d['decor'])) {
            $q->travel = array_map(fn ($l) => ['label' => (string) $l['label'], 'detail' => (string) $l['detail'], 'amount' => (float) $l['amount']], (array) ($d['lines'] ?? []));
            !empty($d['decor']) && $q->travel[] = ['label' => 'Transport décor', 'detail' => '', 'amount' => (float) $d['decor']];
        } else {
            $real = (new QuoteCalculator())->compute($ev);
            $team = count($ev->participations);
            $real['teamTransport'] > 0 && $q->travel[] = ['label' => $team.' personne'.($team > 1 ? 's' : ''), 'detail' => 'd\'après le réalisé de la date', 'amount' => $real['teamTransport']];
            $real['truckKm'] > 0 && $q->travel[] = ['label' => 'Transport décor', 'detail' => $real['truckKm'].' km', 'amount' => round($real['truckKm'] * (float) $ev->truckRate, 2)];
        }
        $q->number = $this->nextNumber($c, $q->issuedOn);

        return $q;
    }

    public function present(Quote $q): array
    {
        $iso = fn (?\DateTimeImmutable $d) => $d?->format('Y-m-d');

        return [
            'id' => $q->id, 'companyId' => $q->company->id, 'number' => $q->number, 'status' => $q->status,
            'statusLabel' => $q->event ? 'Date créée' : Quote::STATUSES[$q->status],
            'showId' => $q->show?->id, 'showTitle' => $q->show?->title ?? '', 'issuedOn' => $iso($q->issuedOn), 'validUntil' => $iso($q->validUntil),
            'sentOn' => $iso($q->sentOn), 'organizer' => $q->organizer, 'venue' => $q->venue, 'city' => $q->city,
            'firstDate' => $iso($q->firstDate), 'lastDate' => $iso($q->lastDate), 'period' => $q->period, 'periodLabel' => self::periodLabel($q),
            'performances' => $q->performances, 'days' => $q->days, 'travel' => $q->travel,
            'mealRate' => (float) $q->mealRate, 'nightRate' => (float) $q->nightRate, 'vatRate' => (float) $q->vatRate, 'notes' => $q->notes,
            'eventId' => $q->event?->id, 'totals' => self::totals($q),
        ];
    }

    /** « 12 et 13 mars 2027 », « 12 au 14 mars 2027 », ou la période en clair */
    public static function periodLabel(Quote $q): string
    {
        if (!$q->firstDate) {
            return $q->period;
        }
        $fmt = fn (\DateTimeImmutable $d, string $p) => (new \IntlDateFormatter('fr_FR', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, 'Europe/Paris', null, $p))->format($d);
        $last = $q->lastDate ?? $q->firstDate;
        if ($last == $q->firstDate) {
            return $fmt($q->firstDate, 'EEEE d MMMM y');
        }
        $span = (int) $q->firstDate->diff($last)->days;

        return $fmt($q->firstDate, $q->firstDate->format('Ym') === $last->format('Ym') ? 'EEEE d' : 'EEEE d MMMM').(1 === $span ? ' et ' : ' au ').$fmt($last, 'EEEE d MMMM y');
    }

    /**
     * Date créée à partir du devis : spectacle, lieu, dates, représentations, cachet, tarifs ; arrivées et départ d'après les jours
     * datés des défraiements ; devis initial rempli (comparé ensuite au réalisé). Option, ou confirmée si le devis est accepté.
     */
    public function createEvent(Quote $q): Event
    {
        $t = self::totals($q);
        $ev = new Event($q->show, $q->venue ?: 'Lieu à préciser', $q->firstDate, $q->lastDate ?? $q->firstDate);
        $ev->city = $q->city;
        $ev->status = 'accepted' === $q->status ? 'confirmed' : 'option';
        $ev->performances = max(1, (int) $t['performancesCount']);
        $ev->fee = number_format($t['cession'], 2, '.', '');
        [$ev->mealRate, $ev->nightRate, $ev->vatRate] = [$q->mealRate, $q->nightRate, $q->vatRate];
        $days = array_values(array_filter(array_map(fn ($d) => $d['day'] ?? null, $q->days)));
        sort($days);
        if ($days && $days[0] < $q->firstDate->format('Y-m-d')) {
            $ev->techArrival = new \DateTimeImmutable($days[0]);
            // Arrivée des artistes : le jour dont l'intitulé parle des artistes, sinon le premier jour avec le plus de monde
            $art = array_values(array_filter($q->days, fn ($d) => ($d['day'] ?? null) && preg_match('/artist|art\./u', Sheet::norm($d['label']))))[0]['day'] ?? null;
            $ev->artisticArrival = $art ? new \DateTimeImmutable($art) : null;
        }
        $last = end($days);
        if ($last && $last > $ev->lastDate->format('Y-m-d')) {
            $ev->departure = new \DateTimeImmutable($last);
        }
        // Devis initial : les déplacements dont l'intitulé parle du décor sont à part (non comparés)
        $isDecor = fn ($l) => (bool) preg_match('/decor/u', Sheet::norm($l['label'].' '.$l['detail']));
        $team = array_values(array_filter($q->travel, fn ($l) => !$isDecor($l)));
        $decor = array_sum(array_map(fn ($l) => (float) $l['amount'], array_filter($q->travel, $isDecor)));
        $ev->signedQuoteNumber = $q->number ?: null;
        $ev->signedQuoteDate = $q->issuedOn;
        $ev->signedTeamTravel = number_format(array_sum(array_map(fn ($l) => (float) $l['amount'], $team)), 2, '.', '');
        $ev->signedMeals = (int) $t['meals'];
        $ev->signedNights = (int) $t['nights'];
        $ev->signedQuoteDetail = array_filter(['show' => $q->show->title, 'organizer' => trim(preg_replace('/\s+/u', ' ', $q->organizer)), 'period' => self::periodLabel($q),
            'performances' => (int) $t['performancesCount'], 'cession' => $t['cession'], 'lunches' => (int) $t['lunches'], 'dinners' => (int) $t['dinners'],
            'allowances' => $t['allowances'], 'lines' => array_map(fn ($l) => ['label' => $l['label'], 'detail' => $l['detail'], 'amount' => (float) $l['amount']], $team),
            'decor' => $decor ?: null, 'totalHt' => $t['totalHt'], 'totalTtc' => $t['totalTtc']], fn ($v) => null !== $v && '' !== $v && [] !== $v);
        $this->em->persist($ev);
        $q->event = $ev;

        return $ev;
    }
}
