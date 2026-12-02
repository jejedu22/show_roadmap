<?php

namespace App\Controller;

use App\Entity\Company;
use App\Entity\Event;
use App\Entity\Person;
use App\Entity\Participation;
use App\Entity\Show;
use App\Entity\Group;
use App\Security\Permissions;
use App\Service\Cessions;
use App\Service\CompanyLogos;
use App\Service\Planning;
use App\Service\Input;
use App\Service\PersonExport;
use App\Service\Themes;
use App\Service\XlsxExporter;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

class CompanyController extends ApiController
{
    #[Route('/api/companies', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $me = $this->me();

        return $this->json(array_map(fn (Company $c) => ['id' => $c->id, 'name' => $c->name, 'theme' => $c->theme, 'logo' => CompanyLogos::url($c), 'showCount' => $c->shows->count(),
            'permissions' => $this->authz->companyPerms($me, $c)], $this->authz->visibleCompanies($me)));
    }

    #[Route('/api/companies', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $this->authz->global($this->me(), 'companies.create');
        $company = new Company(Input::str($this->body($request), 'name') ?: 'Nouvelle compagnie');
        $this->em->persist($company);
        // Le créateur reçoit tous les droits sur sa compagnie, via un groupe « Équipe » dédié
        $group = new Group($this->uniqueGroupName('Équipe '.$company->name), array_keys(Permissions::COMPANY));
        $group->description = 'Tous les droits sur '.$company->name.'.';
        $group->companies->add($company);
        $group->users->add($this->me());
        $this->em->persist($group);
        $this->audit->log('company.create', $company->name, ['group' => $group->name]);

        return $this->savedCompany($company);
    }

    #[Route('/api/companies/{id<\d+>}', methods: ['GET'])]
    public function show(int $id): JsonResponse
    {
        return $this->json($this->presenter->company($this->company($id), $this->me()));
    }

    #[Route('/api/companies/{id<\d+>}', methods: ['PUT'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $company = $this->company($id, 'company.manage');
        $d = $this->body($request);
        $company->name = Input::str($d, 'name') ?: $company->name;
        $company->notes = Input::text($d, 'notes');

        return $this->savedCompany($company);
    }

    /** Tarifs par défaut des nouvelles dates (repas, petit-déjeuner, nuitée, camion, TVA). */
    #[Route('/api/companies/{id<\d+>}/rates', methods: ['PUT'])]
    public function rates(int $id, Request $request): JsonResponse
    {
        $company = $this->company($id, 'company.manage');
        $d = $this->body($request);
        foreach (Company::RATES as $f) {
            $v = Input::float($d, $f);
            if ($v < 0 || ('vatRate' === $f ? $v > 100 : $v > 100000)) {
                throw new BadRequestHttpException('Tarif invalide.');
            }
            $company->$f = number_format($v, 2, '.', '');
        }
        $this->audit->log('company.rates', $company->name, array_combine(Company::RATES, array_map(fn ($f) => $company->$f, Company::RATES)));

        return $this->savedCompany($company);
    }

    /** Applique les tarifs par défaut aux dates à venir (non commencées, non annulées) ; demande aussi « Modifier le devis ». */
    #[Route('/api/companies/{id<\d+>}/rates/apply', methods: ['POST'])]
    public function applyRates(int $id, Planning $planning): JsonResponse
    {
        $company = $this->company($id, 'company.manage');
        $this->authz->company($this->me(), $company, 'finance.edit');
        $today = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris'));
        $n = 0;
        foreach ($planning->companyEvents($company) as $e) {
            if ($e->start() >= $today) {
                foreach (Company::RATES as $f) {
                    $e->$f = $company->$f;
                }
                ++$n;
            }
        }
        $this->audit->log('company.rates_applied', $company->name, ['dates' => $n]);

        return $this->savedCompany($company);
    }

    /** Thème de couleurs de la compagnie (écrans, PDF, exports Excel) ; « » ou null = thème par défaut. */
    #[Route('/api/companies/{id<\d+>}/theme', methods: ['PUT'])]
    public function theme(int $id, Request $request): JsonResponse
    {
        $company = $this->company($id, 'company.manage');
        $key = $this->body($request)['theme'] ?? null;
        $key = '' === $key ? null : $key;
        if (null !== $key && !isset(Themes::THEMES[$key])) {
            throw new BadRequestHttpException('Thème inconnu');
        }
        if ($company->theme !== $key) {
            $this->audit->log('company.theme', $company->name, ['thème' => null === $key ? 'par défaut' : Themes::THEMES[$key]['name']]);
            $company->theme = $key;
        }

        return $this->savedCompany($company);
    }

    /** Suppression définitive (administrateurs) : il faut renvoyer le nom exact de la compagnie. */
    #[Route('/api/companies/{id<\d+>}', methods: ['DELETE'])]
    public function delete(int $id, Request $request): JsonResponse
    {
        $this->authz->global($this->me(), 'companies.delete');
        $company = $this->company($id);
        if (Input::str($this->body($request), 'confirmName') !== $company->name) {
            throw new BadRequestHttpException('Pour confirmer, saisissez exactement le nom de la compagnie.');
        }
        $this->audit->log('company.delete', $company->name);
        $this->em->remove($company);
        $this->em->flush();

        return $this->json(['ok' => true]);
    }

    // ---- Spectacles ----

    /** Suivi des cessions : dates non annulées de la compagnie avec leur cachet (droit « Voir les montants »). */
    #[Route('/api/companies/{id<\d+>}/cessions', methods: ['GET'])]
    public function cessions(int $id, Cessions $cessions): JsonResponse
    {
        $c = $this->authz->company($this->me(), $this->em->find(Company::class, $id), 'finance.view');

        return $this->json(['rows' => $cessions->rows($c),
            'shows' => array_values(array_map(fn ($s) => ['id' => $s->id, 'title' => $s->title], $c->shows->toArray()))]);
    }

    /** Export Excel des cessions : ?year=2026, show (un spectacle, sinon tous), options=0 (sans les options), ttc=1. */
    #[Route('/api/companies/{id<\d+>}/cessions.xlsx', methods: ['GET'])]
    public function exportCessions(int $id, Request $request, Cessions $cessions, XlsxExporter $exporter): Response
    {
        $c = $this->authz->company($this->me(), $this->em->find(Company::class, $id), 'finance.view');
        $show = (int) $request->query->get('show', 0);
        $withOptions = '0' !== $request->query->get('options', '1');
        $year = (int) $request->query->get('year', date('Y'));
        $year = $year >= 1990 && $year <= 2100 ? $year : (int) date('Y');
        $rows = array_values(array_filter($cessions->rows($c), fn ($r) => (!$show || $r['showId'] === $show) && ($withOptions || 'option' !== $r['status'])));
        $shows = [];
        foreach ($c->shows as $s) {
            if (!$show || $s->id === $show) {
                $shows[$s->id] = $s->title;
            }
        }
        if (!$shows) {
            throw new NotFoundHttpException('Spectacle introuvable');
        }
        $name = XlsxExporter::cessionsFilename($c, $year);

        return new Response($exporter->exportCessions($c, $rows, $shows, $year, '1' === $request->query->get('ttc')), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, preg_replace('/[^\x20-\x7E]/', '', $name) ?: 'cessions.xlsx'),
        ]);
    }

    #[Route('/api/companies/{id<\d+>}/shows', methods: ['POST'])]
    public function createShow(int $id, Request $request): JsonResponse
    {
        $company = $this->company($id, 'shows.edit');
        $d = $this->body($request);
        $show = new Show($company, Input::str($d, 'title') ?: throw new BadRequestHttpException('Titre obligatoire'));
        $show->description = Input::text($d, 'description');
        $this->setDefaultPeople($show, $d);
        $this->em->persist($show);

        return $this->savedCompany($company);
    }

    #[Route('/api/shows/{id<\d+>}', methods: ['PUT'])]
    public function updateShow(int $id, Request $request): JsonResponse
    {
        $show = $this->showOr404($id, 'shows.edit');
        $d = $this->body($request);
        $show->title = Input::str($d, 'title') ?: $show->title;
        $show->description = Input::text($d, 'description');
        $this->setDefaultPeople($show, $d);

        return $this->savedCompany($show->company);
    }

    #[Route('/api/shows/{id<\d+>}', methods: ['DELETE'])]
    public function deleteShow(int $id): JsonResponse
    {
        $show = $this->showOr404($id, 'shows.edit');
        if (!$show->events->isEmpty()) {
            throw new ConflictHttpException('Supprimez d\'abord les dates de ce spectacle.');
        }
        $this->em->remove($show);

        return $this->savedCompany($show->company);
    }

    // ---- Annuaire ----

    #[Route('/api/companies/{id<\d+>}/people', methods: ['POST'])]
    public function createPerson(int $id, Request $request): JsonResponse
    {
        $company = $this->company($id, 'people.edit');
        $person = new Person($company);
        $this->fillPerson($person, $this->body($request));
        $this->em->persist($person);

        return $this->savedCompany($company);
    }

    #[Route('/api/people/{id<\d+>}', methods: ['PUT'])]
    public function updatePerson(int $id, Request $request): JsonResponse
    {
        $person = $this->personOr404($id, 'people.edit');
        $this->fillPerson($person, $this->body($request));

        return $this->savedCompany($person->company);
    }

    /** Droit d'accès / portabilité : toutes les données de la personne, en JSON (le téléchargement est noté au journal). */
    #[Route('/api/people/{id<\d+>}/export', methods: ['GET'])]
    public function exportPerson(int $id, PersonExport $export): Response
    {
        $person = $this->personOr404($id, 'people.view');
        $data = $export->export($person, $this->authz->can($this->me(), 'finance.view', $person->company));
        $this->audit->log('person.export', $person->fullName().' — '.$person->company->name, flush: true);
        $name = 'Donnees_'.$person->fullName().'.json';

        return new Response(json_encode($data, \JSON_PRETTY_PRINT | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_THROW_ON_ERROR), 200, [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name, preg_replace('/[^\x20-\x7E]/', '', $name) ?: 'donnees.json'),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    #[Route('/api/people/{id<\d+>}', methods: ['DELETE'])]
    public function deletePerson(int $id): JsonResponse
    {
        $person = $this->personOr404($id, 'people.edit');
        $this->em->remove($person);

        return $this->savedCompany($person->company);
    }

    // ---- Création d'une date ----

    #[Route('/api/shows/{id<\d+>}/events', methods: ['POST'])]
    public function createEvent(int $id, Request $request, Planning $planning): JsonResponse
    {
        $show = $this->showOr404($id, 'events.edit');
        $d = $this->body($request);
        $first = Input::date($d, 'firstDate') ?? throw new BadRequestHttpException('Date de 1re représentation obligatoire');
        $last = Input::date($d, 'lastDate') ?? $first;
        if ($last < $first) {
            throw new BadRequestHttpException('La dernière date précède la première');
        }
        $event = new Event($show, Input::str($d, 'venue') ?: throw new BadRequestHttpException('Lieu obligatoire'), $first, $last);
        $event->city = Input::str($d, 'city', 120);
        $event->performances = $first->diff($last)->days + 1;
        $event->departure = $last;
        $this->em->persist($event);
        // Équipe de la date : l'équipe habituelle du spectacle, moins les personnes décochées (« personIds » ; absent = tout le monde)
        $ids = array_key_exists('personIds', $d) ? array_map('intval', (array) $d['personIds']) : $show->defaultPeople->map(fn ($p) => $p->id)->getValues();
        foreach ($show->company->people as $person) {
            if (in_array($person->id, $ids, true)) {
                $part = new Participation($event, $person);
                $event->participations->add($part);
                $planning->fillDefaultDays($part);
            }
        }

        return $this->savedEvent($event);
    }

    /** Équipe habituelle d'un spectacle (« defaultPersonIds ») : seulement des personnes de la compagnie ; absent = inchangée. */
    private function setDefaultPeople(Show $show, array $d): void
    {
        if (!array_key_exists('defaultPersonIds', $d)) {
            return;
        }
        $ids = array_map('intval', (array) $d['defaultPersonIds']);
        $show->defaultPeople->clear();
        foreach ($show->company->people as $person) {
            in_array($person->id, $ids, true) && $show->defaultPeople->add($person);
        }
    }

    private function showOr404(int $id, string $perm): Show
    {
        $show = $this->em->find(Show::class, $id) ?? throw new NotFoundHttpException('Spectacle introuvable');
        $this->authz->company($this->me(), $show->company, $perm);

        return $show;
    }

    private function personOr404(int $id, string $perm): Person
    {
        $person = $this->em->find(Person::class, $id) ?? throw new NotFoundHttpException('Personne introuvable');
        $this->authz->company($this->me(), $person->company, $perm);

        return $person;
    }

    private function uniqueGroupName(string $name): string
    {
        $name = mb_substr($name, 0, 110);
        $candidate = $name;
        for ($i = 2; $this->em->getRepository(Group::class)->findOneBy(['name' => $candidate]); ++$i) {
            $candidate = "$name ($i)";
        }

        return $candidate;
    }

    private function fillPerson(Person $p, array $d): void
    {
        $p->lastName = Input::str($d, 'lastName', 120) ?: throw new BadRequestHttpException('Le nom est obligatoire');
        $p->firstName = Input::str($d, 'firstName', 120);
        $p->function = $this->lists->check('function', Input::str($d, 'function', 120), $p->function);
        $p->phone = Input::str($d, 'phone', 60);
        $p->email = Input::str($d, 'email');
        $p->diet = Input::str($d, 'diet');
        $p->homeCity = Input::str($d, 'homeCity', 120);
    }
}
