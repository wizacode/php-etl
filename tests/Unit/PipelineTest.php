<?php

/**
 * @author      Wizacha DevTeam <dev@wizacha.com>
 * @copyright   Copyright (c) Wizacha
 * @copyright   Copyright (c) Leonardo Marquine
 * @license     MIT
 */

declare(strict_types=1);

namespace Tests\Unit;

use Generator;
use PHPUnit\Framework\MockObject\MockObject;
use Tests\Tools\AbstractTestCase;
use Wizaplace\Etl\Extractors\Extractor;
use Wizaplace\Etl\Loaders\Loader;
use Wizaplace\Etl\Pipeline;
use Wizaplace\Etl\Row;
use Wizaplace\Etl\Transformers\Transformer;

class PipelineTest extends AbstractTestCase
{
    /** @var MockObject|Row */
    private $row1;

    /** @var MockObject|Row */
    private $row2;

    /** @var MockObject|Row */
    private $row3;

    /** @var MockObject|Extractor */
    private $extractor;

    /** @var MockObject|Transformer */
    private $transformer;

    /** @var MockObject|Loader */
    private $loader;

    private Pipeline $pipeline;

    protected function setUp(): void
    {
        parent::setUp();

        $this->row1 = $this->createMock('Wizaplace\Etl\Row');
        $this->row1->expects(static::any())->method('toArray')->willReturn(['row1']);

        $this->row2 = $this->createMock('Wizaplace\Etl\Row');
        $this->row2->expects(static::any())->method('toArray')->willReturn(['row2']);

        $this->row3 = $this->createMock('Wizaplace\Etl\Row');
        $this->row3->expects(static::any())->method('toArray')->willReturn(['row3']);

        $generator = function (): Generator {
            yield $this->row1;
            yield $this->row2;
            yield $this->row3;
        };

        $this->extractor = $this->createMock('Wizaplace\Etl\Extractors\Extractor');
        $this->extractor->expects(static::any())->method('extract')->willReturn($generator());

        $this->transformer = $this->createMock('Wizaplace\Etl\Transformers\Transformer');

        $this->loader = $this->createMock('Wizaplace\Etl\Loaders\Loader');

        $this->pipeline = new Pipeline();
        $this->pipeline->extractor($this->extractor);
    }

    public function testPipelineFlow(): void
    {
        $this->row1->expects(static::once())->method('toArray');
        $this->row2->expects(static::once())->method('toArray');
        $this->row3->expects(static::once())->method('toArray');

        $this->extractor->expects(static::once())->method('extract');
        $this->extractor->expects(static::once())->method('initialize');
        $this->extractor->expects(static::once())->method('finalize');

        $this->transformer->expects(static::exactly(3))->method('transform')
            ->with(static::callback($this->expectRowsInOrder($this->row1, $this->row2, $this->row3)));
        $this->transformer->expects(static::once())->method('initialize');
        $this->transformer->expects(static::once())->method('finalize');

        $this->loader->expects(static::exactly(3))->method('load')
            ->with(static::callback($this->expectRowsInOrder($this->row1, $this->row2, $this->row3)));
        $this->loader->expects(static::once())->method('initialize');
        $this->loader->expects(static::once())->method('finalize');

        $this->pipeline->pipe($this->transformer);
        $this->pipeline->pipe($this->loader);

        static::assertEquals(
            [['row1'], ['row2'], ['row3']],
            $this->pipelineToArray($this->pipeline)
        );
    }

    public function testLimitNumberOfRows(): void
    {
        $this->pipeline->limit(1);

        static::assertEquals([['row1']], $this->pipelineToArray($this->pipeline));
    }

    public function testSkipInitialRows(): void
    {
        $this->pipeline->skip(2);

        static::assertEquals([['row3']], $this->pipelineToArray($this->pipeline));

        $this->pipeline->skip(3);

        static::assertEquals([], $this->pipelineToArray($this->pipeline));
    }

    public function testLimitAfterSkippingRows(): void
    {
        $this->pipeline->skip(1);
        $this->pipeline->limit(1);

        static::assertEquals([['row2']], $this->pipelineToArray($this->pipeline));
    }

    public function testDiscardRows(): void
    {
        $this->row2->expects(static::once())->method('discarded')->willReturn(true);

        $this->pipeline->pipe($this->transformer);
        $this->pipeline->pipe($this->loader);

        $this->transformer->expects(static::exactly(2))->method('transform')
            ->with(static::callback($this->expectRowsInOrder($this->row1, $this->row3)));
        $this->loader->expects(static::exactly(2))->method('load')
            ->with(static::callback($this->expectRowsInOrder($this->row1, $this->row3)));

        // The data has marked as discarded, but it is still present in the pipeline, therefore we still expect to have
        // row2 in the output when the pipeline is converted to an array.
        static::assertEquals(
            [['row1'], ['row2'], ['row3']],
            $this->pipelineToArray($this->pipeline)
        );
    }

    public function testRecursionWhenConsecutiveRowsDiscarded(): void
    {
        $allowedStackSize = 50;

        $transformer = $this->createMock('Wizaplace\Etl\Transformers\Transformer');
        $loader = $this->createMock('Wizaplace\Etl\Loaders\Loader');

        $numRows = $allowedStackSize * 2;
        $toNotDiscard = (int) floor($numRows / 10);
        $currentRow = null;
        $generator = function () use (&$currentRow, $allowedStackSize, $numRows, $toNotDiscard): Generator {
            $i = 0;
            while ($i < $numRows) {
                $actualStackSize = count(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, $allowedStackSize));
                self::assertLessThan($allowedStackSize, $actualStackSize);

                $row = $this->createMock('Wizaplace\Etl\Row');
                $row->expects(static::any())->method('toArray')->willReturn(["row$i"]);
                $i++;
                if ($i > $toNotDiscard) {
                    $row->expects(static::any())->method('discarded')->willReturn(true);
                }
                $currentRow = $row;
                yield $row;
            }
        };

        $extractor = $this->createMock('Wizaplace\Etl\Extractors\Extractor');
        $extractor->expects(static::any())->method('extract')->willReturn($generator());

        $pipeline = new Pipeline();
        $pipeline->extractor($extractor);

        $pipeline->pipe($transformer);
        $pipeline->pipe($loader);

        $isCurrentRow = static function (Row $actual) use (&$currentRow): bool {
            return $actual === $currentRow;
        };
        $transformer->expects(static::exactly($toNotDiscard))->method('transform')
            ->with(static::callback($isCurrentRow));
        $loader->expects(static::exactly($toNotDiscard))->method('load')
            ->with(static::callback($isCurrentRow));

        $this->pipelineToArray($pipeline);
    }

    private function expectRowsInOrder(Row ...$rows): callable
    {
        return static function (Row $actual) use (&$rows): bool {
            return array_shift($rows) === $actual;
        };
    }

    protected function pipelineToArray(Pipeline $pipeline): array
    {
        return array_map(
            function (Row $row): array {
                return $row->toArray();
            },
            iterator_to_array($pipeline)
        );
    }
}
