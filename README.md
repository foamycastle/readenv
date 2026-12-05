# readenv

A small, dependency-free PHP library for reading `.env` files.

It parses a `.env` file into a read-only lookup object. Keys are case-insensitive and can be written with dots or underscores (`api.key` or `API_KEY`). Values are returned as strings. The library does **not** modify `getenv()`, `$_ENV` or `$_SERVER`.

## Requirements

- PHP 8.4 or later
- Composer (for autoloading)

## Installation

The package is autoloaded via PSR-4 under the `Foamycastle\Readenv` namespace from `src/`. From the repository root:

```sh
composer install
```

Then include Composer's autoloader:

```php
require 'vendor/autoload.php';
```

## Usage

```php
use Foamycastle\Readenv\EnvLoader;
use Foamycastle\Readenv\PathException;

try {
    $loader = new EnvLoader(__DIR__ . '/.env');
} catch (PathException $e) {
    // the path does not exist, is not a file, or is not readable
    exit($e->getMessage());
}

$env = $loader->getLines();

$env->get('API_KEY');  // exact key (case-insensitive)
$env->get('api.key');  // dots match underscores in the file's key
$env->get('missing');  // "" when the key is not defined
```

`get()` always returns a string. A key that isn't defined returns an empty string, so a defined-but-empty value and a missing key look the same.

## `.env` syntax

```sh
# Full-line comments start with '#', and may be indented
APP_NAME=readenv
PORT = 8080                     # spaces around '=' are ignored

# Inline comments: '#' preceded by whitespace ends an unquoted value
DEBUG=true # comment            # -> true
PASSWORD=pass#word              # -> pass#word ('#' not preceded by whitespace)

# Quotes: one matching pair of " or ' is removed
GREETING="Hello, world"         # -> Hello, world
TAG="has # inside" # comment    # -> has # inside

# Escapes inside quotes: \" (or \' in single quotes) and \\
QUOTE="say \"hi\""              # -> say "hi"
NAME='it\'s'                    # -> it's
PATH_WIN="C:\path\to"           # -> C:\path\to (other backslashes are kept)

# Shell-style export prefix
export TOKEN=abc123             # -> key TOKEN

# Multi-line values: a quoted value continues until its closing quote
CERT="-----BEGIN CERT-----
MIIB...
-----END CERT-----"
```

The rules in full:

- **Lines.** `\n`, `\r\n` and `\r` line endings are all accepted. Blank lines, comment lines and lines without `=` are skipped. A line is split on the first `=`, and the key and value are trimmed.
- **Keys.** Keys are case-insensitive. A leading lowercase `export ` is removed; a key that is literally `export` still works. If a key appears more than once, the last value wins.
- **Unquoted values.** These are taken as written, up to an inline comment.
- **Quoted values.** Everything up to the first unescaped closing quote is used, and anything after it is ignored. Inside the quotes, `\\` becomes `\`, and `\"` or `\'` (matching the surrounding quote) becomes the quote character. Other backslashes are left as written.
- **Multi-line values.** If a quoted value has no closing quote on its line, the following lines are added (joined with a newline and kept exactly as written, including blank lines and lines starting with `#`) until the closing quote is found.
- **Unclosed quotes.** If no closing quote appears before the end of the file, the value is treated as unquoted and keeps its opening quote. A missing closing quote takes in every line up to the next quote character in the file, so check for unbalanced quotes if values look wrong.

### Not supported

- Escape sequences other than the quote and backslash (`\n`, `\t`, …)
- Variable interpolation (`${OTHER_VAR}`)

## Key lookup

`get()` lowercases the requested key and first looks for an exact match. If that fails, it compares the requested key with each defined key after replacing `_` with `.` in the defined key.

| Key in `.env` | `get('API_KEY')` | `get('api_key')` | `get('api.key')` |
|---|---|---|---|
| `API_KEY` | ✅ | ✅ | ✅ |
| `API.KEY` | ❌ | ❌ | ✅ |

## API

| Class / interface | Purpose |
|---|---|
| `Loader` (`EnvLoaderInterface`) | `__construct(string $path)` reads and parses the file. `getLines(): EnvObjectInterface` returns the parsed values. |
| `EnvObject` (`EnvObjectInterface`) | `get(string $key): string` looks up a value. |
| `PathException` | Thrown by `Loader` when the path does not exist, is not a file, or is not readable. |

## Development

There is no test suite yet. `loader_test.php` is a quick manual check that loads `./.env` and prints a few lookups:

```sh
php loader_test.php
```
