<?php

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Carnet d'hébergements (Administration → Listes) : hôtels et appartements où l'on revient. Choisi pour une date, il y est
 * copié (hébergement de la date) : modifier le carnet ne change pas les dates qui l'utilisent déjà.
 */
#[ORM\Entity]
#[ORM\Table(name: 'lodging_book')]
class LodgingBook
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    public ?int $id = null;

    #[ORM\Column(length: 255)]
    public string $name = '';

    #[ORM\Column(length: 120)]
    public string $city = '';

    #[ORM\Column(length: 255)]
    public string $address = '';

    #[ORM\Column(length: 60)]
    public string $phone = '';

    #[ORM\Column(length: 1000)]
    public string $website = '';

    #[ORM\Column(type: Types::TEXT)]
    public string $details = '';
}
