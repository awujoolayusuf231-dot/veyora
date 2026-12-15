<?php

namespace App\\Contracts;

interface LogisticsProvider
{
    public function key(): string;

    public function name(): string;

    public function supportsReceiverPaidDelivery(): bool;

    public function supports(array $destination, array $parcel): bool;

    public function createDeliveryNote(array $order, array $parcel): array;
}
