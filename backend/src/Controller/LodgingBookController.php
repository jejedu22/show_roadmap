<?php

namespace App\Controller;

use App\Entity\LodgingBook;
use App\Service\Import\Sheet;
use App\Service\Input;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/** Carnet d'hébergements : lu par tout utilisateur connecté (choix dans l'équipe d'une date), modifié avec « Gérer les listes ». */
class LodgingBookController extends ApiController
{
    #[Route('/api/lodging-book', methods: ['GET'])]
    public function all(): JsonResponse
    {
        $this->me();

        return $this->json($this->entries());
    }

    /**
     * Ajout au carnet ; un hébergement de même nom dans la même ville (casse et accents ignorés) est mis à jour
     * (« Ajouter au carnet » depuis le séjour d'une date, après correction).
     */
    #[Route('/api/admin/lodging-book', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $this->authz->global($this->me(), 'lists.manage');
        $d = $this->body($request);
        $key = fn (LodgingBook $b) => Sheet::norm($b->name).'|'.Sheet::norm($b->city);
        $entry = new LodgingBook();
        $this->fill($entry, $d);
        $same = array_values(array_filter($this->em->getRepository(LodgingBook::class)->findAll(), fn ($b) => $key($b) === $key($entry)))[0] ?? null;
        if ($same) {
            $this->fill($same, $d);
        } else {
            $this->em->persist($entry);
        }
        $this->audit->log($same ? 'lodging_book.update' : 'lodging_book.create', trim($entry->name.' — '.$entry->city, ' —'), flush: true);

        return $this->json($this->entries());
    }

    #[Route('/api/admin/lodging-book/{id<\d+>}', methods: ['PUT'])]
    public function update(int $id, Request $request): JsonResponse
    {
        $this->authz->global($this->me(), 'lists.manage');
        $entry = $this->em->find(LodgingBook::class, $id) ?? throw new NotFoundHttpException('Hébergement introuvable');
        $this->fill($entry, $this->body($request));
        $this->audit->log('lodging_book.update', trim($entry->name.' — '.$entry->city, ' —'), flush: true);

        return $this->json($this->entries());
    }

    #[Route('/api/admin/lodging-book/{id<\d+>}', methods: ['DELETE'])]
    public function delete(int $id): JsonResponse
    {
        $this->authz->global($this->me(), 'lists.manage');
        $entry = $this->em->find(LodgingBook::class, $id) ?? throw new NotFoundHttpException('Hébergement introuvable');
        $this->em->remove($entry);
        $this->audit->log('lodging_book.delete', trim($entry->name.' — '.$entry->city, ' —'), flush: true);

        return $this->json($this->entries());
    }

    private function fill(LodgingBook $b, array $d): void
    {
        $b->name = Input::str($d, 'name', 255) ?: throw new BadRequestHttpException('Nom de l\'hébergement obligatoire');
        $b->city = Input::str($d, 'city', 120);
        $b->address = Input::str($d, 'address', 255);
        $b->phone = Input::str($d, 'phone', 60);
        $b->website = Input::url($d, 'website');
        $b->details = Input::text($d, 'details');
    }

    /** @return list<array<string, mixed>> par ville puis par nom */
    private function entries(): array
    {
        $all = $this->em->getRepository(LodgingBook::class)->findAll();
        usort($all, fn ($a, $b) => [Sheet::norm($a->city), Sheet::norm($a->name)] <=> [Sheet::norm($b->city), Sheet::norm($b->name)]);

        return array_map(fn (LodgingBook $b) => ['id' => $b->id, 'name' => $b->name, 'city' => $b->city, 'address' => $b->address,
            'phone' => $b->phone, 'website' => $b->website, 'details' => $b->details], $all);
    }
}
