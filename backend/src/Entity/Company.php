<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Company
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 255)]
    public string $name = '';

    #[ORM\Column(type: Types::TEXT)]
    public string $notes = '';

    /** Clé d'API Orfeo, chiffrée (voir Secrets) ; null = non connectée. */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    public ?string $orfeoToken = null;

    /** Nom de l'organisation Orfeo reliée, pour l'affichage. */
    #[ORM\Column(length: 255, options: ['default' => ''])]
    public string $orfeoOrganization = '';

    /** Thème de couleurs de la compagnie (écrans, PDF, exports Excel) ; null = thème par défaut de l'application */
    #[ORM\Column(length: 20, nullable: true)]
    public ?string $theme = null;

    /** Tarifs par défaut des nouvelles dates (HT) : repas, petit-déjeuner, nuitée, camion (€ / km), TVA (%) */
    public const RATES = ['mealRate', 'breakfastRate', 'nightRate', 'truckRate', 'vatRate'];

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, options: ['default' => '21.40'])]
    public string $mealRate = '21.40';

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, options: ['default' => '7.00'])]
    public string $breakfastRate = '7.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, options: ['default' => '0.00'])]
    public string $nightRate = '0.00';

    #[ORM\Column(type: Types::DECIMAL, precision: 10, scale: 2, options: ['default' => '1.10'])]
    public string $truckRate = '1.10';

    #[ORM\Column(type: Types::DECIMAL, precision: 5, scale: 2, options: ['default' => '5.50'])]
    public string $vatRate = '5.50';

    /** Date du logo (Paramètres) ; null = pas de logo. L'image est dans CompanyLogo. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    public ?\DateTimeImmutable $logoAt = null;

    /** @var Collection<int, Show> */
    #[ORM\OneToMany(targetEntity: Show::class, mappedBy: 'company', cascade: ['remove'])]
    #[ORM\OrderBy(['title' => 'ASC'])]
    public Collection $shows;

    /** @var Collection<int, Person> */
    #[ORM\OneToMany(targetEntity: Person::class, mappedBy: 'company', cascade: ['remove'])]
    #[ORM\OrderBy(['lastName' => 'ASC', 'firstName' => 'ASC'])]
    public Collection $people;

    public function __construct(string $name = '')
    {
        $this->name = $name;
        $this->shows = new ArrayCollection();
        $this->people = new ArrayCollection();
    }
}
