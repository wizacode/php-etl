<?php

/**
 * @author      Wizacha DevTeam <dev@wizacha.com>
 * @copyright   Copyright (c) Wizacha
 * @copyright   Copyright (c) Leonardo Marquine
 * @license     MIT
 */

declare(strict_types=1);

namespace Tests\Unit\Extractors;

use Tests\Tools\AbstractTestCase;
use Wizaplace\Etl\Exception\InvalidInputException;
use Wizaplace\Etl\Exception\IoException;
use Wizaplace\Etl\Extractors\Csv;
use Wizaplace\Etl\Row;

class CsvTest extends AbstractTestCase
{
    public function testDefaultOptions(): void
    {
        $expected = [
            new Row(['id' => 1, 'name' => 'John Doe', 'email' => 'johndoe@email.com']),
            new Row(['id' => 2, 'name' => 'Jane Doe', 'email' => 'janedoe@email.com']),
        ];

        $extractor = new Csv();

        $extractor->input(__DIR__ . '/../data/simple.csv');

        static::assertEquals($expected, iterator_to_array($extractor->extract()));
    }

    public function testUtf8BomBeforeQuotedHeader(): void
    {
        $csv = "\xEF\xBB\xBF\"last, first\",id\nDoe,1\n";
        $extractor = new Csv();
        $extractor->input('data://text/plain;base64,' . base64_encode($csv));

        static::assertEquals(
            [new Row(['last, first' => 'Doe', 'id' => '1'])],
            iterator_to_array($extractor->extract())
        );
    }

    public function testUtf8BomBeforeQuotedFirstValueWithoutHeader(): void
    {
        $csv = "\xEF\xBB\xBF\"Doe, Jane\",1\nSmith,2\n";
        $extractor = new Csv();
        $extractor->input('data://text/plain;base64,' . base64_encode($csv));
        $extractor->options([Csv::COLUMNS => ['name' => 1, 'id' => 2]]);

        static::assertEquals(
            [new Row(['name' => 'Doe, Jane', 'id' => '1']), new Row(['name' => 'Smith', 'id' => '2'])],
            iterator_to_array($extractor->extract())
        );
    }

    public function testBlankLinesBeforeCsvHeader(): void
    {
        $csv = "\xEF\xBB\xBF\r\n\r\n\"last, first\",id\r\nDoe,1\r\n";
        $extractor = new Csv();
        $extractor->input('data://text/plain;base64,' . base64_encode($csv));

        static::assertEquals(
            [new Row(['last, first' => 'Doe', 'id' => '1'])],
            iterator_to_array($extractor->extract())
        );
    }

    public function testEmptyInputYieldsNoRows(): void
    {
        $extractor = new Csv();
        $extractor->input('php://memory');

        static::assertSame([], iterator_to_array($extractor->extract()));
    }

    public function testCustomDelimiterAndEnclosure(): void
    {
        $expected = [
            new Row(['id' => 1, 'name' => 'John Doe', 'email' => 'johndoe@email.com']),
            new Row(['id' => 2, 'name' => 'Jane Doe', 'email' => 'janedoe@email.com']),
        ];

        $extractor = new Csv();

        $extractor->input(__DIR__ . '/../data/quoted.csv');
        $extractor->options(
            [
                $extractor::DELIMITER => '|',
                $extractor::ENCLOSURE => '#',
            ]
        );

        static::assertEquals($expected, iterator_to_array($extractor->extract()));
    }

    public function testFilteringColumns(): void
    {
        $expected = [
            new Row(['id' => 1, 'email' => 'johndoe@email.com']),
            new Row(['id' => 2, 'email' => 'janedoe@email.com']),
        ];

        $extractor = new Csv();

        $extractor->input(__DIR__ . '/../data/simple.csv');
        $extractor->options(
            [
                $extractor::COLUMNS => ['id', 'email'],
            ]
        );

        static::assertEquals($expected, iterator_to_array($extractor->extract()));
    }

    public function testFilteringColumnsWithMoreAskedColumnsThanReallyAvailable(): void
    {
        $extractor = new Csv();
        $extractor->input(__DIR__ . '/../data/simple.csv');

        // Without error handling (no BC). No message or error is expected.
        $extractor->options(
            [
                $extractor::COLUMNS => ['id', 'email', 'foo', 'bar'],
            ]
        );
        $data = [];
        foreach ($extractor->extract() as $row) {
            $data[] = $row;
        }

        // With error handling
        $extractor->options(
            [
                $extractor::COLUMNS => ['id', 'email', 'foo', 'bar'],
                $extractor::THROW_ERROR => true,
            ]
        );
        try {
            foreach ($extractor->extract() as $row) {
                static::fail('Since we asked more columns than available, an exception was expected');
            }
        } catch (InvalidInputException $exception) {
            static::assertEquals(
                'Asked columns quantity (4) is higher than the one really available (2)',
                $exception->getMessage()
            );
        }
    }

    public function testFilteringColumnsWithIncompleteLine(): void
    {
        $extractor = new Csv();
        $extractor->input(__DIR__ . '/../data/incomplete_line.csv');

        // Without error handling (no BC).
        $extractor->options(
            [
                $extractor::COLUMNS => ['id', 'name', 'email'],
            ]
        );
        try {
            $count = 1;
            foreach ($extractor->extract() as $row) {
                $count++;
            }
        } catch (\Throwable $exception) {
            static::assertEquals(
                'Undefined array key 2',
                $exception->getMessage()
            );
        }

        // With error handling
        $extractor->options(
            [
                $extractor::COLUMNS => ['id', 'name', 'email'],
                $extractor::THROW_ERROR => true,
            ]
        );
        try {
            $count = 1;
            foreach ($extractor->extract() as $row) {
                if (3 === $count) {
                    static::fail('Since we asked more columns than available, an exception was expected');
                }
                $count++;
            }
        } catch (InvalidInputException $exception) {
            static::assertEquals(
                'Row with index #4 only contains 2 elements while 3 were expected.',
                $exception->getMessage()
            );
        }
    }

    public function testFilteringColumnsWithUnavailableField(): void
    {
        $extractor = new Csv();
        $extractor->input(__DIR__ . '/../data/incomplete_line.csv');

        // Without error handling (no BC).
        $extractor->options(
            [
                $extractor::COLUMNS => ['id', 'email'],
            ]
        );
        try {
            $count = 1;
            foreach ($extractor->extract() as $row) {
                $count++;
            }
        } catch (\Throwable $exception) {
            static::assertEquals(
                'Undefined array key 2',
                $exception->getMessage()
            );
        }

        // With error handling
        $extractor->options(
            [
                $extractor::COLUMNS => ['id', 'email'],
                $extractor::THROW_ERROR => true,
            ]
        );
        try {
            $count = 1;
            foreach ($extractor->extract() as $row) {
                if (3 === $count) {
                    static::fail('Since we asked a field not available, an exception was expected');
                }
                $count++;
            }
        } catch (InvalidInputException $exception) {
            static::assertEquals(
                "Row with index #4 does not have the 'email' field.",
                $exception->getMessage()
            );
        }
    }

    public function testMissingMappedHeaderUsesColumnValidation(): void
    {
        $extractor = new Csv();
        $extractor->input(__DIR__ . '/../data/simple.csv');
        $options = [Csv::COLUMNS => ['id' => 'identifier', 'missing' => 'alias']];
        $extractor->options($options);

        static::assertEquals(
            [new Row(['identifier' => 1]), new Row(['identifier' => 2])],
            iterator_to_array($extractor->extract())
        );

        $extractor->options($options + [Csv::THROW_ERROR => true]);
        $this->expectException(InvalidInputException::class);
        $this->expectExceptionMessage('Asked columns quantity (2) is higher than the one really available (1)');
        iterator_to_array($extractor->extract());
    }

    public function testMappingColumns(): void
    {
        $expected = [
            new Row(['id' => 1, 'email_address' => 'johndoe@email.com']),
            new Row(['id' => 2, 'email_address' => 'janedoe@email.com']),
        ];

        $extractor = new Csv();

        $extractor->input(__DIR__ . '/../data/simple.csv');
        $extractor->options(
            [
                $extractor::COLUMNS => ['id' => 'id', 'email' => 'email_address'],
            ]
        );

        static::assertEquals($expected, iterator_to_array($extractor->extract()));
    }

    public function testCustomColumnsIndexesWhenThereIsNoHeader(): void
    {
        $expected = [
            new Row(['id' => 1, 'name' => 'John Doe', 'email' => 'johndoe@email.com']),
            new Row(['id' => 2, 'name' => 'Jane Doe', 'email' => 'janedoe@email.com']),
        ];

        $extractor = new Csv();

        $extractor->input(__DIR__ . '/../data/headless.csv');
        $extractor->options(
            [
                $extractor::COLUMNS => ['id' => 1, 'name' => 2, 'email' => 3],
            ]
        );

        static::assertEquals($expected, iterator_to_array($extractor->extract()));
    }

    public function testMultiLineCsv(): void
    {
        $expected = [
            new Row(
                [
                    'id' => '1',
                    'name' => 'John

Doe',
                    'email' => 'johndoe@email.com',
                ]
            ),
            new Row(
                [
                    'id' => '2',
                    'name' => 'Jane Doe',
                    'email' => 'mail:
janedoe@email.com',
                ]
            ),
        ];

        $extractor = new Csv();
        $extractor->input(__DIR__ . '/../data/multiline.csv');

        static::assertEquals($expected, iterator_to_array($extractor->extract()));
    }

    public function testBackslashEscapesInHeaderAndValue(): void
    {
        $extractor = new Csv();
        $extractor->input(__DIR__ . '/../data/escaped_quotes.csv');

        static::assertEquals(
            [new Row(['a\"b' => 'c\"d', 'name' => 'example'])],
            iterator_to_array($extractor->extract())
        );
    }

    public function testMultiLineHeadCsv(): void
    {
        $expected = [
            new Row(
                [
                    'Column 1' => 'Value 1',
                    'Column 2' => 'Value 2',
                    "Multi-Line\nColumn 3" => 'Value 3',
                ]
            ),
        ];

        $extractor = new Csv();
        $extractor->input(__DIR__ . '/../data/multiline_head.csv');

        static::assertEquals($expected, iterator_to_array($extractor->extract()));
    }

    public function testMissingFile(): void
    {
        $extractor = new Csv();
        $extractor->input(__DIR__ . '/../data/csv3trgrtg.csv');

        try {
            foreach ($extractor->extract() as $element) {
                static::fail('Since the file does not exist, an exception was expected');
            }
        } catch (IoException $exception) {
            static::assertEquals(
                "Impossible to open the file '" . __DIR__ . "/../data/csv3trgrtg.csv'",
                $exception->getMessage()
            );
        }
    }
}
