<?php

namespace App\Service;

use App\Entity\Company;
use App\Entity\Event;

/**
 * Suivi des cessions d'une compagnie : une ligne par date non annulée, avec le cachet HT saisi dans le devis (et TTC),
 * le nombre de représentations et la cession du devis initial (pour signaler un écart). Le mois retenu est celui de la
 * première représentation (premier jour de la date).
 */
class Cessions
{
    public function __construct(private Planning $planning)
    {
    }

    /** @return list<array{id: int, showId: int, showTitle: string, venue: string, city: string, firstDate: string, lastDate: string, status: string,
     *                     performances: int, fee: float, feeTtc: float, vatRate: float, signedCession: ?float}> */
    public function rows(Company $c): array
    {
        return array_map(fn (Event $e) => [
            'id' => $e->id, 'showId' => $e->show->id, 'showTitle' => $e->show->title, 'venue' => $e->venue, 'city' => $e->city,
            'firstDate' => $e->firstDate->format('Y-m-d'), 'lastDate' => $e->lastDate->format('Y-m-d'), 'status' => $e->status,
            'performances' => $e->performances, 'fee' => round((float) $e->fee, 2), 'feeTtc' => round((float) $e->fee * (1 + (float) $e->vatRate / 100), 2),
            'vatRate' => (float) $e->vatRate,
            'signedCession' => isset($e->signedQuoteDetail['cession']) ? (float) $e->signedQuoteDetail['cession'] : null,
        ], $this->planning->companyEvents($c));
    }
}
