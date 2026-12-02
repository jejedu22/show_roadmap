<?php

namespace App\Service;

use App\Entity\Company;
use App\Entity\Event;
use App\Entity\Person;
use App\Entity\User;
use App\Security\Authz;
use App\Security\Permissions;

/** Représentation JSON des entités pour le front. */
class Presenter
{
    public function __construct(private Planning $planning, private QuoteCalculator $quotes, private Readiness $readiness, private Authz $authz)
    {
    }

    /** Droits de l'utilisateur sur la compagnie ; sans utilisateur (PDF partagé, export interne) : tout. */
    private function perms(Company $c, ?User $user): array
    {
        return $user ? $this->authz->companyPerms($user, $c) : array_keys(Permissions::COMPANY);
    }

    /** Retire les coordonnées personnelles sans le droit « Voir les coordonnées ». */
    private function personFor(Person $p, array $perms): array
    {
        $data = $this->person($p);

        return in_array('people.view', $perms, true) ? $data : ['phone' => '', 'email' => '', 'diet' => ''] + $data;
    }

    /** Avancement sans les montants pour qui ne voit pas les finances. */
    private function readinessFor(Event $e, array $perms): array
    {
        $r = $this->readiness->compute($e);
        if (!in_array('finance.view', $perms, true)) {
            $r['steps'] = array_values(array_filter($r['steps'], fn ($s) => !in_array($s['key'], ['quote', 'signed'], true)));
            $r['todo'] = array_values(array_filter($r['todo'], fn ($t) => 'quote' !== $t['step']));
            $counted = array_filter($r['steps'], fn ($s) => !($s['optional'] ?? false));
            $r['done'] = count(array_filter($counted, fn ($s) => $s['done']));
            $r['total'] = count($counted);
        }
        if (!in_array('share.manage', $perms, true)) {
            $r['todo'] = array_values(array_filter($r['todo'], fn ($t) => 'roadmap' !== $t['step']));
        }

        return $r;
    }

    /** @return array<string, mixed>|null devis initial : valeurs comparées au réalisé et détail (lignes de déplacement, etc.) */
    public function signedQuote(Event $e): ?array
    {
        if (null === $e->signedQuoteNumber && null === $e->signedTeamTravel && null === $e->signedMeals && null === $e->signedNights && !$e->signedQuoteDetail) {
            return null;
        }
        $d = (array) $e->signedQuoteDetail;

        return [
            'number' => $e->signedQuoteNumber, 'date' => Input::iso($e->signedQuoteDate), 'signedOn' => Input::iso($e->signedOn),
            'teamTravel' => null === $e->signedTeamTravel ? null : (float) $e->signedTeamTravel, 'meals' => $e->signedMeals, 'nights' => $e->signedNights,
            'show' => (string) ($d['show'] ?? ''), 'organizer' => (string) ($d['organizer'] ?? ''), 'period' => (string) ($d['period'] ?? ''),
            'performances' => $d['performances'] ?? null, 'cession' => $d['cession'] ?? null,
            'lunches' => $d['lunches'] ?? null, 'dinners' => $d['dinners'] ?? null, 'allowances' => $d['allowances'] ?? null,
            'lines' => array_values((array) ($d['lines'] ?? [])), 'decor' => $d['decor'] ?? null, 'totalHt' => $d['totalHt'] ?? null, 'totalTtc' => $d['totalTtc'] ?? null,
        ];
    }

    /** Membres de l'équipe d'une date, pour les pastilles (initiales). */
    private function team(Event $e): array
    {
        return $e->participations->map(fn ($p) => ['id' => $p->person->id, 'name' => trim($p->person->firstName.' '.$p->person->lastName),
            'initials' => mb_strtoupper(mb_substr($p->person->firstName, 0, 1).mb_substr($p->person->lastName, 0, 1))])->getValues();
    }

    /** Utilisateur connecté : son profil et ses droits d'administration. */
    public function user(User $u): array
    {
        return ['id' => $u->id, 'email' => $u->email, 'name' => $u->name, 'isAdmin' => $u->isAdmin, 'isActive' => $u->isActive,
            'permissions' => $this->authz->globalPerms($u),
            'groups' => $u->groups->map(fn ($g) => ['id' => $g->id, 'name' => $g->name])->getValues()];
    }

    public function person(Person $p): array
    {
        return ['id' => $p->id, 'lastName' => $p->lastName, 'firstName' => $p->firstName, 'fullName' => $p->fullName(),
            'function' => $p->function, 'phone' => $p->phone, 'email' => $p->email, 'diet' => $p->diet, 'homeCity' => $p->homeCity];
    }

    public function eventSummary(Event $e): array
    {
        return ['id' => $e->id, 'showId' => $e->show->id, 'showTitle' => $e->show->title, 'venue' => $e->venue, 'city' => $e->city,
            'status' => $e->status, 'firstDate' => Input::iso($e->firstDate), 'lastDate' => Input::iso($e->lastDate),
            'start' => Input::iso($e->start()), 'end' => Input::iso($e->end()), 'teamSize' => $e->participations->count()];
    }

    public function company(Company $c, ?User $user = null): array
    {
        $perms = $this->perms($c, $user);
        $events = $this->planning->companyEvents($c);
        $cancelled = [];
        foreach ($c->shows as $s) {
            foreach ($s->events as $e) {
                if ('cancelled' === $e->status) {
                    $cancelled[] = $e;
                }
            }
        }

        return [
            'id' => $c->id, 'name' => $c->name, 'notes' => $c->notes, 'permissions' => $perms,
            'orfeo' => ['connected' => null !== $c->orfeoToken, 'organization' => $c->orfeoOrganization], 'theme' => $c->theme,
            'defaultRates' => array_combine(Company::RATES, array_map(fn ($f) => (float) $c->$f, Company::RATES)),
            'logo' => CompanyLogos::url($c),
            'shows' => $c->shows->map(fn ($s) => ['id' => $s->id, 'title' => $s->title, 'description' => $s->description,
                'eventCount' => $s->events->count(), 'defaultPersonIds' => $s->defaultPeople->map(fn ($p) => $p->id)->getValues()])->getValues(),
            'people' => $c->people->map(fn (Person $p) => $this->personFor($p, $perms))->getValues(),
            'events' => array_map(function (Event $e) use ($events, $perms) {
                $overlaps = array_values(array_filter($events, fn (Event $o) => $e->overlaps($o)));
                $mine = $e->participations->map(fn ($p) => $p->person->id)->toArray();
                $conflicts = [];
                foreach ($overlaps as $o) {
                    foreach ($o->participations as $p) {
                        if (in_array($p->person->id, $mine, true)) {
                            $conflicts[$p->person->id] = $p->person->firstName ?: $p->person->lastName;
                        }
                    }
                }

                return $this->eventSummary($e) + [
                    'overlaps' => array_map(fn (Event $o) => ['id' => $o->id, 'showTitle' => $o->show->title, 'venue' => $o->venue], $overlaps),
                    'conflicts' => array_values($conflicts),
                    'team' => $this->team($e),
                    'readiness' => $this->readinessFor($e, $perms),
                ];
            }, $events),
            'cancelledEvents' => array_map(fn (Event $e) => $this->eventSummary($e), $cancelled),
        ];
    }

    public function event(Event $e, ?User $user = null): array
    {
        $perms = $this->perms($e->show->company, $user);
        $finance = in_array('finance.view', $perms, true);
        $conflicts = $this->planning->personConflicts($e);
        $used = [];
        foreach ($e->participations as $p) {
            $used[$p->person->id] = true;
        }
        $dec = fn (string $x) => (float) $x;

        $data = $this->eventSummary($e) + [
            'permissions' => $perms,
            'companyId' => $e->show->company->id, 'companyName' => $e->show->company->name, 'companyLogo' => CompanyLogos::url($e->show->company),
            'companyShows' => (function () use ($e) {
                $shows = array_map(fn ($s) => ['id' => $s->id, 'title' => $s->title], $e->show->company->shows->toArray());
                usort($shows, fn ($a, $b) => strcasecmp($a['title'], $b['title']));

                return $shows;
            })(),
            'address' => $e->address, 'venueContact' => $e->venueContact, 'notes' => $e->notes,
            'techArrival' => Input::iso($e->techArrival), 'artisticArrival' => Input::iso($e->artisticArrival),
            'departure' => Input::iso($e->departure), 'performances' => $e->performances,
            'rates' => ['mealRate' => $dec($e->mealRate), 'breakfastRate' => $dec($e->breakfastRate), 'nightRate' => $dec($e->nightRate),
                'truckRate' => $dec($e->truckRate), 'vatRate' => $dec($e->vatRate), 'fee' => $dec($e->fee), 'transportBudget' => $dec($e->transportBudget)],
            'dates' => array_map(fn ($d) => $d->format('Y-m-d'), $e->spanDates()),
            'participations' => $e->participations->map(fn ($p) => [
                'id' => $p->id, 'person' => $this->personFor($p->person, $perms), 'role' => $p->role, 'roomType' => $p->roomType, 'roomWith' => null === $p->roomGroup ? [] : array_values(array_map(fn ($o) => $o->id,
                    array_filter($e->participations->toArray(), fn ($o) => $o !== $p && $o->roomGroup === $p->roomGroup))),
                'departureCity' => $p->departureCity, 'lodgingId' => $p->lodging?->id, 'selfLodged' => $p->selfLodged, 'lodgingNote' => $p->lodgingNote, 'note' => $p->note,
                'days' => array_combine(
                    $p->days->map(fn ($d) => $d->day->format('Y-m-d'))->getValues(),
                    $p->days->map(fn ($d) => ['night' => $d->night, 'meals' => $d->meals, 'breakfast' => $d->breakfast])->getValues(),
                ) ?: new \stdClass(),
                'legs' => array_map(fn ($l) => ['id' => $l->id, 'direction' => $l->direction, 'day' => Input::iso($l->day),
                    'origin' => $l->origin, 'destination' => $l->destination, 'depTime' => $l->depTime, 'arrTime' => $l->arrTime,
                    'mode' => $l->mode, 'travelClass' => $l->travelClass, 'trainNumber' => $l->trainNumber, 'reference' => $l->reference, 'price' => $finance ? (float) $l->price : null,
                    'bookedOn' => Input::iso($l->bookedOn), 'note' => $l->note, 'bookingUrl' => $l->bookingUrl], self::byTime($p->legs->toArray(), 'depTime')),
                // Dépenses et remboursements : montants seulement, jamais dans la feuille de route
                'expenses' => $finance ? $p->expenses->map(fn ($x) => ['id' => $x->id, 'direction' => $x->direction, 'day' => Input::iso($x->day),
                    'kind' => $x->kind, 'amount' => (float) $x->amount, 'comment' => $x->comment])->getValues() : [],
                'conflicts' => array_map(fn (Event $o) => ['id' => $o->id, 'showTitle' => $o->show->title, 'venue' => $o->venue],
                    $conflicts[$p->person->id] ?? []),
            ])->getValues(),
            'availablePeople' => array_values(array_map(fn (Person $p) => $this->personFor($p, $perms),
                array_filter($e->show->company->people->toArray(), fn (Person $p) => !isset($used[$p->id])))),
            'lodgings' => $e->lodgings->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'address' => $l->address,
                'phone' => $l->phone, 'website' => $l->website, 'details' => $l->details])->getValues(),
            'trucks' => $e->trucks->map(fn ($t) => ['id' => $t->id, 'label' => $t->label, 'km' => (float) $t->km])->getValues(),
            'extras' => $e->extras->map(fn ($x) => ['id' => $x->id, 'label' => $x->label, 'amount' => (float) $x->amount,
                'kind' => $x->kind])->getValues(),
            'sections' => $e->sections->map(fn ($s) => ['id' => $s->id, 'title' => $s->title, 'body' => $s->body,
                // Mise en forme : filtrée à l'enregistrement et de nouveau ici (affichée telle quelle dans le PDF et l'écran)
                'html' => null !== $s->html ? RichText::sanitize($s->html) : RichText::fromText($s->body), 'rich' => null !== $s->html,
                'position' => $s->position])->getValues(),
            'schedule' => array_map(fn ($s) => ['id' => $s->id, 'day' => Input::iso($s->day), 'time' => $s->time,
                'label' => $s->label, 'detail' => $s->detail,
                // Représentation (même règle que les invitations) : mise en évidence dans le planning de la feuille de route
                'isPerformance' => str_contains(Import\Sheet::norm($s->label), 'representation')], self::byTime($e->schedule->toArray(), 'time')),
            // Invitations : jamais dans la feuille de route
            'invitationQuota' => $e->invitationQuota,
            'detaxeQuota' => $e->detaxeQuota,
            'invitationPerformances' => array_map(fn ($s) => ['id' => $s->id, 'day' => Input::iso($s->day), 'time' => $s->time, 'detail' => $s->detail,
                'quota' => $s->invitationQuota, 'detaxeQuota' => $s->detaxeQuota], Invitations::performances($e)),
            'invitations' => $e->invitations->map(fn ($i) => ['id' => $i->id, 'kind' => $i->kind, 'ticket' => $i->ticket, 'lastName' => $i->lastName, 'firstName' => $i->firstName,
                'structure' => $i->structure, 'places' => $i->places, 'performanceId' => $i->performance?->id])->getValues(),
            'invitationSummary' => Invitations::summary($e),
            'overlaps' => array_map(fn (Event $o) => $this->eventSummary($o), $this->planning->overlaps($e)),
            'team' => $this->team($e),
            'readiness' => $this->readinessFor($e, $perms),
            'costShare' => ['token' => in_array('share.manage', $perms, true) && $finance ? $e->costShareToken : null,
                'sharedAt' => $finance ? $e->costSharedAt?->format(\DATE_ATOM) : null, 'expiresOn' => $finance ? Input::iso($e->costShareExpiresOn) : null,
                'active' => $finance && null !== $e->costShareToken && Event::linkValid($e->costShareExpiresOn)],
            'share' => ['token' => in_array('share.manage', $perms, true) ? $e->shareToken : null, 'sharedAt' => $e->sharedAt?->format(\DATE_ATOM),
                'expiresOn' => Input::iso($e->shareExpiresOn), 'active' => null !== $e->shareToken && Event::linkValid($e->shareExpiresOn),
                'defaultExpiresOn' => Input::iso($e->defaultShareExpiry()), 'maxExpiresOn' => Input::iso($e->maxShareExpiry()),
                'emails' => in_array('people.view', $perms, true) ? array_values(array_filter($e->participations->map(fn ($p) => $p->person->email)->getValues())) : []],
            'quote' => $this->quotes->compute($e),
            // Devis initial (signé) : comparé au réalisé (déplacements de l'équipe, repas, nuitées), avec son détail ; null si rien de saisi
            'signedQuote' => $finance ? $this->signedQuote($e) : null,
            'personCosts' => $this->quotes->personCosts($e),
        ];
        if (!$finance) {
            unset($data['rates'], $data['quote'], $data['personCosts']);
            [$data['trucks'], $data['extras']] = [[], []];
        }

        return $data;
    }

    /** Par jour puis heure réelle (« 9h10 » avant « 11h02 »), l'ordre de saisie départageant les ex æquo. */
    private static function byTime(array $items, string $field): array
    {
        usort($items, fn ($a, $b) => [$a->day, Input::minutes($a->$field)] <=> [$b->day, Input::minutes($b->$field)]);

        return $items;
    }
}
