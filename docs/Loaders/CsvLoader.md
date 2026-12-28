# CsvLoader

CSV files generation.

```php
/** @var \Wizaplace\Etl\Loaders\CsvLoader $csvLoader */
$etl->load($csvLoader, 'outputFileName', $options);
```

> **Warning:** by default, values are written as they are. If the file contains data you do not control and is meant to be opened in a spreadsheet application, enable the [escape formulas](#escape-formulas) option to protect against CSV injection.

## Options

### Delimiter

Field delimiter (one character only).

| Type   | Default value |
| ------ | ------------- |
| string | ;             |

```php
$options = [CsvLoader::DELIMITER => ';'];
```

### Enclosure

Enclosure character (one character only).

| Type   | Default value |
| ------ | ------------- |
| string | "             |

```php
$options = [CsvLoader::ENCLOSURE => '"'];
```

### Escaping character

Escaping character (one character only).

| Type   | Default value |
| ------ | ------------- |
| string | \\            |

```php
$options = [CsvLoader::ESCAPE_CHAR' => '\\'];
```

### Line per file

How many lines each file should contains at max (-1 = no limit).

If **no limit**, the loader will output in one file

> **Example**: outputFile.csv.

Else the loader will split the data into multiple files, with their names suffixed by the file's number.

> **Example**: outputFile_1.csv / outputFile_2.csv / ...

| Type    | Default value |
| ------- | ------------- |
| integer | -1            |

```php
$options = [CsvLoader::LINE_PER_FILE => 1000];
```

### Escape formulas

Protects against [CSV injection](https://owasp.org/www-community/attacks/CSV_Injection). Enable it when the file contains data you do not control (user input for instance) and is meant to be opened in a spreadsheet application.

| Type    | Default value |
| ------- | ------------- |
| boolean | false         |

```php
$options = [CsvLoader::ESCAPE_FORMULAS => true];
```

When enabled:

- Values and headers starting with `=`, `+`, `-`, `@`, a tab, a carriage return or a line feed are prefixed with a single quote (`'`). Numeric values, such as `-5` or `+33612345678`, are left untouched.
- The **escaping character** option is ignored. Spreadsheet applications do not support it, so a value could use it to break out of its cell.

Be aware that:

- The single quote is part of the data: a program reading the file will see it. Leave this option disabled for files that are not meant for spreadsheet applications.
- The file must be opened with the delimiter and the enclosure it was written with. Otherwise, values may be split into other cells and the protection bypassed.
- No escaping strategy is guaranteed to be safe in every spreadsheet application.
