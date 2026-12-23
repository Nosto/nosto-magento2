<?php
/**
 * Copyright (c) 2026, Nosto Solutions Ltd
 * All rights reserved.
 */

namespace Nosto\Tagging\Model\Oauth;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Store\Model\Store;
use Nosto\NostoException;

/**
 * Stores one-time PKCE authorization transactions until their callback arrives.
 */
class PkceTransactionStorage
{
    private const CACHE_KEY_PREFIX = 'nosto_oauth_pkce_';
    private const LIFETIME = 600;

    private CacheInterface $cache;
    private SerializerInterface $serializer;

    public function __construct(CacheInterface $cache, SerializerInterface $serializer)
    {
        $this->cache = $cache;
        $this->serializer = $serializer;
    }

    /**
     * @throws NostoException
     */
    public function create(Store $store): PkceTransaction
    {
        try {
            $transaction = new PkceTransaction(
                $this->randomValue(32),
                $this->randomValue(64),
                (int)$store->getId()
            );
            $saved = $this->cache->save(
                $this->serializer->serialize([
                    'code_verifier' => $transaction->getCodeVerifier(),
                    'store_id' => $transaction->getStoreId(),
                ]),
                $this->getCacheKey($transaction->getState()),
                [],
                self::LIFETIME
            );
            if (!$saved) {
                throw new NostoException('Unable to store OAuth authorization');
            }
            return $transaction;
        } catch (\Exception $e) {
            throw new NostoException('Unable to start OAuth authorization', 0, $e);
        }
    }

    /**
     * Returns and removes a transaction so its state cannot be replayed.
     *
     * @throws NostoException
     */
    public function consume(?string $state): PkceTransaction
    {
        if ($state === null || $state === '') {
            throw new NostoException('Missing OAuth state');
        }

        $cacheKey = $this->getCacheKey($state);
        $serializedTransaction = $this->cache->load($cacheKey);
        $this->cache->remove($cacheKey);
        if ($serializedTransaction === false) {
            throw new NostoException('Invalid or expired OAuth state');
        }

        try {
            $transaction = $this->serializer->unserialize($serializedTransaction);
            if (!is_array($transaction)
                || !isset($transaction['code_verifier'], $transaction['store_id'])
                || !is_string($transaction['code_verifier'])
                || !is_int($transaction['store_id'])
            ) {
                throw new NostoException('Invalid OAuth transaction');
            }
            return new PkceTransaction($state, $transaction['code_verifier'], $transaction['store_id']);
        } catch (NostoException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new NostoException('Invalid OAuth transaction', 0, $e);
        }
    }

    private function getCacheKey(string $state): string
    {
        return self::CACHE_KEY_PREFIX . hash('sha256', $state);
    }

    private function randomValue(int $bytes): string
    {
        return rtrim(strtr(base64_encode(random_bytes($bytes)), '+/', '-_'), '=');
    }
}
