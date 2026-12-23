<?php

declare(strict_types=1);

namespace Nosto\Tagging\Test\Unit\Model\Oauth;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Store\Model\Store;
use Nosto\NostoException;
use Nosto\Tagging\Model\Oauth\PkceTransactionStorage;
use PHPUnit\Framework\TestCase;

class PkceTransactionStorageTest extends TestCase
{
    public function testCreatesAndConsumesOneTimeTransaction(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $serializer = $this->createMock(SerializerInterface::class);
        $store = $this->createMock(Store::class);
        $store->method('getId')->willReturn(3);

        $serializer->expects($this->once())
            ->method('serialize')
            ->willReturn('serialized-transaction');
        $cache->expects($this->once())
            ->method('save')
            ->with(
                'serialized-transaction',
                $this->stringStartsWith('nosto_oauth_pkce_'),
                [],
                600
            )
            ->willReturn(true);

        $storage = new PkceTransactionStorage($cache, $serializer);
        $created = $storage->create($store);

        $cache->expects($this->once())
            ->method('load')
            ->willReturn('serialized-transaction');
        $cache->expects($this->once())
            ->method('remove');
        $serializer->expects($this->once())
            ->method('unserialize')
            ->with('serialized-transaction')
            ->willReturn([
                'code_verifier' => $created->getCodeVerifier(),
                'store_id' => 3,
            ]);

        $consumed = $storage->consume($created->getState());

        $this->assertSame($created->getState(), $consumed->getState());
        $this->assertSame($created->getCodeVerifier(), $consumed->getCodeVerifier());
        $this->assertSame(3, $consumed->getStoreId());
    }

    public function testRejectsMissingState(): void
    {
        $storage = new PkceTransactionStorage(
            $this->createMock(CacheInterface::class),
            $this->createMock(SerializerInterface::class)
        );

        $this->expectException(NostoException::class);
        $storage->consume(null);
    }
}
