<?php
/**
 * Copyright (c) 2026, Nosto Solutions Ltd
 * All rights reserved.
 */

namespace Nosto\Tagging\Model\Oauth;

/**
 * A single, short-lived OAuth authorization transaction.
 */
class PkceTransaction
{
    private string $state;
    private string $codeVerifier;
    private int $storeId;

    public function __construct(string $state, string $codeVerifier, int $storeId)
    {
        $this->state = $state;
        $this->codeVerifier = $codeVerifier;
        $this->storeId = $storeId;
    }

    public function getState(): string
    {
        return $this->state;
    }

    public function getCodeVerifier(): string
    {
        return $this->codeVerifier;
    }

    public function getStoreId(): int
    {
        return $this->storeId;
    }
}
