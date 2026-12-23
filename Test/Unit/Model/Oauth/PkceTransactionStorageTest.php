<?php

declare(strict_types=1);

namespace Nosto\Tagging\Test\Unit\Model\Oauth;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Store\Model\Store;
use Nosto\NostoException;
use Nosto\Tagging\Model\Oauth\PkceTransactionStorage;
use PHPUnit\Framework\TestCase;

class PkceTransactionStorageTest extends TestCase
{
    /**
     * @covers \Nosto\Tagging\Model\Oauth\PkceTransactionStorage::create()
     * @covers \Nosto\Tagging\Model\Oauth\PkceTransactionStorage::consume()
     * @uses \Nosto\Tagging\Model\Oauth\PkceTransaction
     */
    public function testCreatesAndConsumesOneTimeTransaction(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $serializer = $this->createMock(SerializerInterface::class);
        $lockManager = $this->createMock(LockManagerInterface::class);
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

        $storage = new PkceTransactionStorage($cache, $serializer, $lockManager);
        $created = $storage->create($store);

        $lockManager->expects($this->once())
            ->method('lock')
            ->with($this->stringStartsWith('nosto_oauth_pkce_lock_'), 0)
            ->willReturn(true);
        $lockManager->expects($this->once())->method('unlock');
        $cache->expects($this->once())
            ->method('load')
            ->willReturn('serialized-transaction');
        $cache->expects($this->once())->method('remove')->willReturn(true);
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

    /**
     * @covers \Nosto\Tagging\Model\Oauth\PkceTransactionStorage::consume()
     */
    public function testRejectsMissingState(): void
    {
        $storage = new PkceTransactionStorage(
            $this->createMock(CacheInterface::class),
            $this->createMock(SerializerInterface::class),
            $this->createMock(LockManagerInterface::class)
        );

        $this->expectException(NostoException::class);
        $storage->consume(null);
    }

    /**
     * @covers \Nosto\Tagging\Model\Oauth\PkceTransactionStorage::consume()
     */
    public function testRejectsStateAlreadyBeingProcessed(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $lockManager = $this->createMock(LockManagerInterface::class);
        $lockManager->expects($this->once())->method('lock')->willReturn(false);
        $cache->expects($this->never())->method('load');

        $storage = new PkceTransactionStorage(
            $cache,
            $this->createMock(SerializerInterface::class),
            $lockManager
        );

        $this->expectException(NostoException::class);
        $storage->consume('state');
    }

    /**
     * @covers \Nosto\Tagging\Model\Oauth\PkceTransactionStorage::consume()
     */
    public function testRejectsFailedTransactionRemoval(): void
    {
        $cache = $this->createMock(CacheInterface::class);
        $cache->expects($this->once())->method('load')->willReturn('serialized-transaction');
        $cache->expects($this->once())->method('remove')->willReturn(false);
        $lockManager = $this->createMock(LockManagerInterface::class);
        $lockManager->expects($this->once())->method('lock')->willReturn(true);
        $lockManager->expects($this->once())->method('unlock');

        $storage = new PkceTransactionStorage(
            $cache,
            $this->createMock(SerializerInterface::class),
            $lockManager
        );

        $this->expectException(NostoException::class);
        $storage->consume('state');
    }
}
