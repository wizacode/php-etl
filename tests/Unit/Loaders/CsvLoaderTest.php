<?php

/**
 * @author      Wizacha DevTeam <dev@wizacha.com>
 * @copyright   Copyright (c) Wizacha
 * @copyright   Copyright (c) Leonardo Marquine
 * @license     MIT
 */

declare(strict_types=1);

namespace Tests\Unit\Loaders;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Tools\AbstractTestCase;
use Wizaplace\Etl\Loaders\CsvLoader;
use Wizaplace\Etl\Row;

class CsvLoaderTest extends AbstractTestCase
{
    /** @var string|false|mixed */
    protected $outputPath;

    private CsvLoader $csvLoader;

    protected function setUp(): void
    {
        parent::setUp();

        $path = tempnam('/tmp', 'phpunit_');
        if (false === $path) {
            static::fail('Could not create temp file');
        }
        $this->outputPath = "{$path}.csv";

        $this->csvLoader = new CsvLoader();
        $this->csvLoader->output($this->outputPath);
        $this->csvLoader->initialize();
    }

    /**
     * Test CSV loading with 2 rows and no options
     */
    public function testLoadCsvNoOption(): void
    {
        $row1 = $this->productRowFactory('Table', 10.5, 'A simple table');
        $row2 = $this->productRowFactory('Chair', 305.75, 'A \"deluxe chair\". You need it!');

        $this->csvLoader->load($row1);
        $this->csvLoader->load($row2);
        $this->csvLoader->finalize();

        // Opening generated file
        $handle = fopen($this->outputPath, 'r');

        $line = fgets($handle);
        static::assertEquals('"Product name";Price;Description', trim($line));

        $line = fgets($handle);
        static::assertEquals('Table;10.5;"A simple table"', trim($line));

        $line = fgets($handle);
        static::assertEquals('Chair;305.75;"A \"deluxe chair\". You need it!"', trim($line));
    }

    /**
     * Test CSV loading with 2 rows and custom options
     */
    public function testLoadCsvCustomOptions(): void
    {
        $row1 = $this->productRowFactory('Table', 10.5, 'A simple table');
        $row2 = $this->productRowFactory('Chair', 305.75, 'A #|deluxe chair#|. You need it!');

        // Custom options
        $this->csvLoader->options(
            [
                $this->csvLoader::DELIMITER => ',',
                $this->csvLoader::ENCLOSURE => '|',
                $this->csvLoader::ESCAPE_CHAR => '#',
            ]
        );
        $this->csvLoader->load($row1);
        $this->csvLoader->load($row2);
        $this->csvLoader->finalize();

        // Opening generated file
        $handle = fopen($this->outputPath, 'r');

        $line = fgets($handle);
        static::assertEquals('|Product name|,Price,Description', trim($line));

        $line = fgets($handle);
        static::assertEquals('Table,10.5,|A simple table|', trim($line));

        $line = fgets($handle);
        static::assertEquals('Chair,305.75,|A #|deluxe chair#|. You need it!|', trim($line));
    }

    /**
     * Test CSV loading with 3 rows and 1 row per file
     */
    public function testLoadCsvMultipleFiles(): void
    {
        // 1 line per file
        $this->csvLoader->options([$this->csvLoader::LINE_PER_FILE => 1]);
        $this->csvLoader->initialize();

        \array_map(
            function (Row $row): void {
                $this->csvLoader->load($row);
            },
            [
                $this->productRowFactory('Table', 10.50, 'A simple table'),
                $this->productRowFactory('Chair', 305.75, 'A "deluxe chair". You need it!'),
                $this->productRowFactory('Desk', 12.2, 'Basic, really boring.'),
            ]
        );

        $this->csvLoader->finalize();

        $expectedResults = [
            1 => 'Table;10.5;"A simple table"',
            2 => 'Chair;305.75;"A ""deluxe chair"". You need it!"',
            3 => 'Desk;12.2;"Basic, really boring."',
        ];

        // We should have 3 files
        for ($i = 1; $i <= 3; $i++) {
            $handle = fopen(
                $this->csvLoader->getFileUri($this->outputPath, 1, $i),
                'r'
            );

            $line = fgets($handle);
            static::assertEquals('"Product name";Price;Description', trim($line));

            $line = fgets($handle);
            static::assertEquals($expectedResults[$i], trim($line));
        }
    }

    #[DataProvider('formulaProvider')]
    public function testEscapeFormulas(mixed $value, string $expected): void
    {
        $this->csvLoader->options([CsvLoader::ESCAPE_FORMULAS => true]);
        $this->csvLoader->load(new Row(['value' => $value, 'end' => 'end']));
        $this->csvLoader->finalize();

        static::assertSame([['value', 'end'], [$expected, 'end']], $this->readAsSpreadsheet());
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function formulaProvider(): array
    {
        $stringable = new class () {
            public function __toString(): string
            {
                return '=1+1';
            }
        };

        return [
            'equal' => ['=1+1', "'=1+1"],
            'plus' => ['+1+1', "'+1+1"],
            'minus' => ['-1+1', "'-1+1"],
            'at' => ['@SUM(1)', "'@SUM(1)"],
            'tab' => ["\t=1+1", "'\t=1+1"],
            'carriage return' => ["\r=1+1", "'\r=1+1"],
            'line feed' => ["\n=1+1", "'\n=1+1"],
            'stringable' => [$stringable, "'=1+1"],
            'enclosure breakout' => ['x\";=1+1;"', 'x\";=1+1;"'],
            'negative number' => [-5, '-5'],
            'negative numeric string' => ['-5.2', '-5.2'],
            'phone number' => ['+33612345678', '+33612345678'],
            'text' => ['a=b', 'a=b'],
            'empty' => ['', ''],
            'null' => [null, ''],
        ];
    }

    public function testEscapeFormulasInHeaders(): void
    {
        $this->csvLoader->options([CsvLoader::ESCAPE_FORMULAS => true]);
        $this->csvLoader->load(new Row(['=1+1' => 'a']));
        $this->csvLoader->finalize();

        static::assertSame([["'=1+1"], ['a']], $this->readAsSpreadsheet());
    }

    public function testFormulasAreNotEscapedByDefault(): void
    {
        $this->csvLoader->load(new Row(['value' => '=1+1']));
        $this->csvLoader->finalize();

        static::assertSame([['value'], ['=1+1']], $this->readAsSpreadsheet());
    }

    /**
     * Read the generated file like a spreadsheet application does: without any escape character.
     *
     * @return array<int, array<int, string|null>>
     */
    private function readAsSpreadsheet(): array
    {
        $handle = fopen($this->outputPath, 'r');
        $rows = [];

        while ($row = fgetcsv($handle, 0, ';', '"', '')) {
            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }

    /**
     * Returning new row for testing
     */
    private function productRowFactory(string $name, float $price, string $description): Row
    {
        return new Row(
            [
                'Product name' => $name,
                'Price' => $price,
                'Description' => $description,
            ]
        );
    }
}
