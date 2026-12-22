<?php

declare(strict_types=1);

namespace App\Services\Routing;

/** Swappable routing backend (hosted openrouteservice now, own server later). */
interface RoutingProvider
{
    /**
     * @param array<string,array> $requests key => request body (openrouteservice directions format)
     * @return array<string,Route|RoutingException>
     */
    public function many(array $requests): array;
}
