<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/** Une personne rattachée à une date (équipe de la date). */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['event_id', 'person_id'])]
class Participation
{

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'participations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Event $event;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Person $person;

    #[ORM\Column(length: 120)]
    public string $role = '';

    /** single / double / twin / appartement */
    #[ORM\Column(length: 40)]
    public string $roomType = 'single';

    /**
     * Chambre partagée : les participants de la date qui ont le même numéro occupent la même chambre (double, twin : deux
     * personnes au plus ; appartement : autant que nécessaire). null = seul dans sa chambre.
     */
    #[ORM\Column(nullable: true)]
    public ?int $roomGroup = null;

    /** Types de chambre qui se partagent, avec le nombre d'occupants au plus (null = sans limite) */
    public const SHARED_ROOMS = ['double' => 2, 'twin' => 2, 'appartement' => null];
    public const ROOM_TYPES = ['single' => 'Single', 'double' => 'Double', 'twin' => 'Twin', 'appartement' => 'Appartement'];

    #[ORM\Column(length: 120)]
    public string $departureCity = '';

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public ?Lodging $lodging = null;

    /** Se loge par ses propres moyens : ni chambre dans la rooming-list, ni nuitées comptées au devis */
    #[ORM\Column(options: ['default' => false])]
    public bool $selfLodged = false;

    /** Précision de l'hébergement autonome (« chez sa famille », « camping-car ») */
    #[ORM\Column(length: 120, options: ['default' => ''])]
    public string $lodgingNote = '';

    #[ORM\Column(length: 255)]
    public string $note = '';

    /** @var Collection<int, Day> */
    #[ORM\OneToMany(targetEntity: Day::class, mappedBy: 'participation', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['day' => 'ASC'])]
    public Collection $days;

    /** @var Collection<int, Leg> */
    #[ORM\OneToMany(targetEntity: Leg::class, mappedBy: 'participation', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['day' => 'ASC', 'depTime' => 'ASC'])]
    public Collection $legs;

    /** @var Collection<int, TravelExpense> dépenses et remboursements de l'aller et du retour */
    #[ORM\OneToMany(targetEntity: TravelExpense::class, mappedBy: 'participation', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['day' => 'ASC', 'id' => 'ASC'])]
    public Collection $expenses;

    public function __construct(Event $event, Person $person)
    {
        $this->event = $event;
        $this->person = $person;
        $this->role = $person->function;
        $this->departureCity = $person->homeCity;
        $this->days = new ArrayCollection();
        $this->legs = new ArrayCollection();
        $this->expenses = new ArrayCollection();
    }

    public function day(\DateTimeInterface $d): ?Day
    {
        foreach ($this->days as $x) {
            if ($x->day->format('Y-m-d') === $d->format('Y-m-d')) {
                return $x;
            }
        }

        return null;
    }
}
