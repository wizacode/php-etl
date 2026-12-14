<?php

/**
 * @author      Wizacha DevTeam <dev@wizacha.com>
 * @copyright   Copyright (c) Wizacha
 * @copyright   Copyright (c) Leonardo Marquine
 * @license     MIT
 */

declare(strict_types=1);

namespace Tests\Unit\Database;

use Tests\Tools\AbstractTestCase;
use Wizaplace\Etl\Database\Manager;

class ManagerTest extends AbstractTestCase
{
    public function testDefaultConnection(): void
    {
        $factory = $this->createMock('Wizaplace\Etl\Database\ConnectionFactory');

        $manager = new Manager($factory);
        $manager->addConnection(['options']);

        static::assertEquals(['default' => ['options']], $manager->getConfig());
    }

    public function testConnectionWithCustomName(): void
    {
        $factory = $this->createMock('Wizaplace\Etl\Database\ConnectionFactory');

        $manager = new Manager($factory);
        $manager->addConnection(['options'], 'custom');

        static::assertEquals(['custom' => ['options']], $manager->getConfig());
    }

    public function testGetQueryBuilderInstanceForGivenConnection(): void
    {
        $factory = $this->createMock('Wizaplace\Etl\Database\ConnectionFactory');
        $factory->expects(static::once())->method('make')->with([])->willReturn($this->createMock('PDO'));

        $manager = new Manager($factory);
        $manager->addConnection([]);

        static::assertInstanceOf('Wizaplace\Etl\Database\Query', $manager->query('default'));
    }

    public function testGetStatementBuilderInstanceForGivenConnection(): void
    {
        $factory = $this->createMock('Wizaplace\Etl\Database\ConnectionFactory');
        $factory->expects(static::once())->method('make')->with([])->willReturn($this->createMock('PDO'));

        $manager = new Manager($factory);
        $manager->addConnection([]);

        static::assertInstanceOf('Wizaplace\Etl\Database\Statement', $manager->statement('default'));
    }

    public function testGetTransactionManagerInstanceForGivenConnection(): void
    {
        $factory = $this->createMock('Wizaplace\Etl\Database\ConnectionFactory');
        $factory->expects(static::once())->method('make')->with([])->willReturn($this->createMock('PDO'));

        $manager = new Manager($factory);
        $manager->addConnection([]);

        static::assertInstanceOf('Wizaplace\Etl\Database\Transaction', $manager->transaction('default'));
    }

    public function testGetPdoConnection(): void
    {
        $factory = $this->createMock('Wizaplace\Etl\Database\ConnectionFactory');
        $factory->expects(static::once())->method('make')->with([])->willReturn($this->createMock('PDO'));

        $manager = new Manager($factory);
        $manager->addConnection([]);

        static::assertInstanceOf('PDO', $manager->pdo('default'));
    }

    public function testInvalidConnectionThrowsException(): void
    {
        $manager = new Manager($this->createMock('Wizaplace\Etl\Database\ConnectionFactory'));

        $this->expectException('InvalidArgumentException');
        $this->expectExceptionMessage('Database [invalid] not configured.');

        $manager->pdo('invalid');
    }

    public function testRemoveConnection(): void
    {
        $factory = $this->createMock('Wizaplace\Etl\Database\ConnectionFactory');
        $factory->expects(static::once())->method('make')->with(['options2'])->willReturn($this->createMock('PDO'));

        $manager = new Manager($factory);
        $manager->addConnection(['options']);
        $manager->addConnection(['options2'], 'theOtherConnection');

        static::assertEquals(
            ['default' => ['options'], 'theOtherConnection' => ['options2']],
            $manager->getConfig()
        );

        $manager->removeConnection('default');
        static::assertEquals(
            ['theOtherConnection' => ['options2']],
            $manager->getConfig()
        );
        static::assertInstanceOf(\PDO::class, $manager->pdo('theOtherConnection'));

        $manager->removeConnection('theOtherConnection');
        static::expectException(\InvalidArgumentException::class);
        static::expectExceptionMessage('Database [theOtherConnection] not configured.');
        $manager->pdo('theOtherConnection');
    }
}
