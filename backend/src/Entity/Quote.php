<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Devis rédigé pour un organisateur (menu Devis), avant qu'une date existe : représentations, défraiements jour par jour,
 * déplacements de l'équipe et du décor. Un devis accepté devient une date (« Créer la date »), dont il remplit le devis initial.
 */
#[ORM\Entity]
#[ORM\Table(name: 'quote_doc')]
class Quote
{
    public const STATUSES = ['draft' => 'Brouillon', 'sent' => 'Envoyé', 'accepted' => 'Accepté', 'refused' => 'Refusé'];

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    public Company $company;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public ?Show $show = null;

    #[ORM\Column(length: 40)]
    public string $number = '';

    #[ORM\Column(length: 10)]
    public string $status = 'draft';

    /** « Devis fourni le » */
    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    public \DateTimeImmutable $issuedOn;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $validUntil = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $sentOn = null;

    /** Organisateur : structure, service, « à l'attention de » (plusieurs lignes possibles) */
    #[ORM\Column(type: Types::TEXT)]
    public string $organizer = '';

    #[ORM\Column(length: 255)]
    public string $venue = '';

    #[ORM\Column(length: 120)]
    public string $city = '';

    /** Première et dernière représentation ; à défaut, la période en clair */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $firstDate = null;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $lastDate = null;

    #[ORM\Column(length: 120)]
    public string $period = '';

    /** @var list<array{label: string, count: int, tariff: string, amount: float}> représentations (montant HT de la ligne) */
    #[ORM\Column(type: Types::JSON)]
    public array $performances = [];

    /** @var list<array{label: string, day: ?string, people: int, lunches: int, dinners: int, nights: int}> défraiements par jour */
    #[ORM\Column(type: Types::JSON)]
    public array $days = [];

    /** @var list<array{label: string, detail: string, amount: float}> déplacements de l'équipe et du décor */
    #[ORM\Column(type: Types::JSON)]
    public array $travel = [];

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    public string $mealRate = '21.40';

    /** Hôtel + petit-déjeuner par nuit ; 0 = pris en charge par l'organisateur (PEC) */
    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2)]
    public string $nightRate = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2)]
    public string $vatRate = '5.50';

    /** Mentions en bas du devis */
    #[ORM\Column(type: Types::TEXT)]
    public string $notes = '';

    /** Date créée à partir du devis */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public ?Event $event = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    public \DateTimeImmutable $createdAt;

    public function __construct(Company $company)
    {
        $this->company = $company;
        $this->issuedOn = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Paris'));
        $this->createdAt = new \DateTimeImmutable();
        [$this->mealRate, $this->nightRate, $this->vatRate] = [$company->mealRate, $company->nightRate, $company->vatRate];
    }
}
