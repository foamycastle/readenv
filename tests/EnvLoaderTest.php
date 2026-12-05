<?php

declare(strict_types=1);

namespace Foamycastle\Readenv\Tests;

use Foamycastle\Readenv\EnvLoader;
use Foamycastle\Readenv\EnvLoaderInterface;
use Foamycastle\Readenv\EnvObject;
use Foamycastle\Readenv\EnvObjectInterface;
use Foamycastle\Readenv\PathException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EnvLoader::class)]
#[CoversClass(PathException::class)]
#[UsesClass(EnvObject::class)]
final class EnvLoaderTest extends TestCase
{
    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $this->tempFiles = [];
    }

    private function writeEnv(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'readenv');
        self::assertNotFalse($path);
        file_put_contents($path, $contents);
        $this->tempFiles[] = $path;

        return $path;
    }

    private function load(string $contents): EnvObjectInterface
    {
        return (new EnvLoader($this->writeEnv($contents)))->getLines();
    }

    /**
     * Load the contents and assert that every key resolves to the expected value.
     * @param array<string, string> $expected
     */
    private function assertParsesTo(string $contents, array $expected): void
    {
        $env = $this->load($contents);
        foreach ($expected as $key => $value) {
            self::assertSame($value, $env->get($key), "value of '$key'");
        }
    }

    // ---------------------------------------------------------------------
    // file handling
    // ---------------------------------------------------------------------

    public function testImplementsInterface(): void
    {
        self::assertInstanceOf(EnvLoaderInterface::class, new EnvLoader($this->writeEnv('')));
    }

    public function testMissingFileThrowsPathException(): void
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'readenv-does-not-exist-' . uniqid() . '.env';

        $this->expectException(PathException::class);
        $this->expectExceptionMessage("Path to '$path' not found");

        new EnvLoader($path);
    }

    public function testDirectoryThrowsPathException(): void
    {
        $this->expectException(PathException::class);

        new EnvLoader(sys_get_temp_dir());
    }

    public function testEmptyPathThrowsPathException(): void
    {
        $this->expectException(PathException::class);

        new EnvLoader('');
    }

    public function testPathExceptionIsAnException(): void
    {
        $e = new PathException('/some/path');

        self::assertInstanceOf(\Exception::class, $e);
        self::assertSame("Path to '/some/path' not found", $e->getMessage());
    }

    public function testGetLinesReturnsEnvObject(): void
    {
        $loader = new EnvLoader($this->writeEnv("FOO=bar\n"));

        self::assertInstanceOf(EnvObjectInterface::class, $loader->getLines());
    }

    public function testGetLinesIsRepeatable(): void
    {
        $loader = new EnvLoader($this->writeEnv("FOO=bar\n"));

        self::assertSame('bar', $loader->getLines()->get('FOO'));
        self::assertSame('bar', $loader->getLines()->get('FOO'));
    }

    public function testFileIsReadOnlyOnceAtConstruction(): void
    {
        $path = $this->writeEnv("FOO=before\n");
        $loader = new EnvLoader($path);
        file_put_contents($path, "FOO=after\n");

        self::assertSame('before', $loader->getLines()->get('FOO'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function emptyFiles(): iterable
    {
        yield 'empty' => [''];
        yield 'newlines only' => ["\n\n\r\n\r"];
        yield 'whitespace only' => ["   \n\t\n"];
        yield 'comments only' => ["# one\n  # two=2\n"];
        yield 'lines without equals' => ["FOO\nBAR BAZ\n"];
    }

    #[DataProvider('emptyFiles')]
    public function testFilesWithoutAssignmentsYieldNoValues(string $contents): void
    {
        $env = $this->load($contents);

        self::assertSame('', $env->get('FOO'));
        self::assertSame('', $env->get('two'));
        self::assertSame('', $env->get('BAR BAZ'));
    }

    // ---------------------------------------------------------------------
    // line endings
    // ---------------------------------------------------------------------

    /**
     * @return iterable<string, array{string}>
     */
    public static function lineEndings(): iterable
    {
        yield 'LF' => ["\n"];
        yield 'CRLF' => ["\r\n"];
        yield 'CR' => ["\r"];
    }

    #[DataProvider('lineEndings')]
    public function testSupportsLineEndings(string $eol): void
    {
        $this->assertParsesTo(
            implode($eol, ['A=1', '# comment', '', 'B=2', 'C=3']) . $eol,
            ['A' => '1', 'B' => '2', 'C' => '3'],
        );
    }

    public function testSupportsMixedLineEndings(): void
    {
        $this->assertParsesTo("A=1\r\nB=2\nC=3\rD=4", ['A' => '1', 'B' => '2', 'C' => '3', 'D' => '4']);
    }

    public function testLastLineWithoutTrailingNewline(): void
    {
        $this->assertParsesTo("A=1\nB=2", ['A' => '1', 'B' => '2']);
    }

    // ---------------------------------------------------------------------
    // keys, separators and skipped lines
    // ---------------------------------------------------------------------

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function singleAssignments(): iterable
    {
        // basic
        yield 'simple' => ['FOO=bar', 'FOO', 'bar'];
        yield 'empty value' => ['FOO=', 'FOO', ''];
        yield 'spaces around equals' => ['FOO = bar', 'FOO', 'bar'];
        yield 'tabs around equals' => ["FOO\t=\tbar", 'FOO', 'bar'];
        yield 'indented line' => ['    FOO=bar', 'FOO', 'bar'];
        yield 'trailing whitespace' => ["FOO=bar   \t", 'FOO', 'bar'];
        yield 'split on first equals' => ['FOO=a=b==c', 'FOO', 'a=b==c'];
        yield 'inner spaces kept' => ['FOO=hello big   world', 'FOO', 'hello big   world'];
        yield 'lowercase key' => ['foo=bar', 'FOO', 'bar'];
        yield 'dotted key' => ['APP.NAME=x', 'app.name', 'x'];
        yield 'utf-8 value' => ['FOO=héllo wörld ✓', 'FOO', 'héllo wörld ✓'];
        yield 'url value' => ['URL=https://example.com/path?a=1&b=2', 'URL', 'https://example.com/path?a=1&b=2'];

        // export prefix
        yield 'export prefix' => ['export FOO=bar', 'FOO', 'bar'];
        yield 'export with several spaces' => ['export    FOO=bar', 'FOO', 'bar'];
        yield 'export with tab' => ["export\tFOO=bar", 'FOO', 'bar'];
        yield 'indented export' => ['  export FOO=bar', 'FOO', 'bar'];
        yield 'export with quoted value' => ['export FOO="a b"', 'FOO', 'a b'];
        yield 'key named export' => ['export=bar', 'export', 'bar'];
        yield 'key named export with spaces' => ['export = bar', 'export', 'bar'];
        yield 'key starting with export' => ['exportFOO=bar', 'exportFOO', 'bar'];
        yield 'uppercase EXPORT is not a prefix' => ['EXPORT FOO=bar', 'EXPORT FOO', 'bar'];

        // unquoted values and inline comments
        yield 'inline comment' => ['FOO=bar # note', 'FOO', 'bar'];
        yield 'inline comment after tab' => ["FOO=bar\t# note", 'FOO', 'bar'];
        yield 'inline comment without space after hash' => ['FOO=bar #note', 'FOO', 'bar'];
        yield 'hash without preceding space' => ['FOO=pass#word', 'FOO', 'pass#word'];
        yield 'hash at start of value' => ['FOO=#hash', 'FOO', '#hash'];
        yield 'only first inline comment matters' => ['FOO=a # b # c', 'FOO', 'a'];
        yield 'hash in comment-free value kept' => ['COLOR=#ff00ff', 'COLOR', '#ff00ff'];
        yield 'unquoted backslashes kept' => ['PATH=C:\\dir\\n', 'PATH', 'C:\\dir\\n'];
        yield 'unmatched trailing quote kept' => ['FOO=bar"', 'FOO', 'bar"'];
        yield 'quote inside unquoted value kept' => ["FOO=it's", 'FOO', "it's"];
        yield 'no variable expansion' => ['FOO=${BAR}', 'FOO', '${BAR}'];

        // double quotes
        yield 'double quoted' => ['FOO="bar"', 'FOO', 'bar'];
        yield 'double quoted empty' => ['FOO=""', 'FOO', ''];
        yield 'double quoted keeps padding' => ['FOO="  bar  "', 'FOO', '  bar  '];
        yield 'double quoted with spaces around equals' => ['FOO = "bar"', 'FOO', 'bar'];
        yield 'double quoted keeps hash' => ['FOO="a # b"', 'FOO', 'a # b'];
        yield 'double quoted keeps equals' => ['FOO="a=b"', 'FOO', 'a=b'];
        yield 'double quoted with comment' => ['FOO="bar" # note', 'FOO', 'bar'];
        yield 'double quoted with hash inside and comment' => ['FOO="a#b" # note', 'FOO', 'a#b'];
        yield 'text after closing quote dropped' => ['FOO="bar"baz', 'FOO', 'bar'];
        yield 'single quote inside double' => ['FOO="it\'s"', 'FOO', "it's"];
        yield 'only one pair of quotes removed' => ['FOO=""bar""', 'FOO', ''];
        yield 'nested quotes' => ['FOO="\'bar\'"', 'FOO', "'bar'"];

        // single quotes
        yield 'single quoted' => ["FOO='bar'", 'FOO', 'bar'];
        yield 'single quoted empty' => ["FOO=''", 'FOO', ''];
        yield 'single quoted keeps padding' => ["FOO='  bar  '", 'FOO', '  bar  '];
        yield 'single quoted keeps hash' => ["FOO='a # b'", 'FOO', 'a # b'];
        yield 'single quoted with comment' => ["FOO='bar' # note", 'FOO', 'bar'];
        yield 'double quote inside single' => ["FOO='say \"hi\"'", 'FOO', 'say "hi"'];

        // escapes inside quotes
        yield 'escaped double quote' => ['FOO="a\\"b"', 'FOO', 'a"b'];
        yield 'escaped single quote' => ["FOO='a\\'b'", 'FOO', "a'b"];
        yield 'escaped backslash in double' => ['FOO="a\\\\b"', 'FOO', 'a\\b'];
        yield 'escaped backslash in single' => ["FOO='a\\\\b'", 'FOO', 'a\\b'];
        yield 'escaped backslash before closing quote' => ['FOO="a\\\\"', 'FOO', 'a\\'];
        yield 'other quote escape kept in double' => ['FOO="a\\\'b"', 'FOO', "a\\'b"];
        yield 'other quote escape kept in single' => ["FOO='a\\\"b'", 'FOO', 'a\\"b'];
        yield 'windows path kept' => ['FOO="C:\\path\\to"', 'FOO', 'C:\\path\\to'];
        yield 'backslash n not decoded' => ['FOO="a\\nb"', 'FOO', 'a\\nb'];
        yield 'backslash t not decoded' => ['FOO="a\\tb"', 'FOO', 'a\\tb'];
        yield 'escaped quote then comment' => ['FOO="a\\"" # note', 'FOO', 'a"'];
        yield 'escaped quotes only' => ['FOO="\\"\\""', 'FOO', '""'];

        // unclosed quotes on a single (last) line
        yield 'unclosed double quote' => ['FOO="bar', 'FOO', '"bar'];
        yield 'unclosed single quote' => ["FOO='bar", 'FOO', "'bar"];
        yield 'escaped closing quote is not a close' => ['FOO="abc\\"', 'FOO', '"abc\\"'];
        yield 'unclosed quote with inline comment' => ['FOO="bar # note', 'FOO', '"bar'];
        yield 'lone quote' => ['FOO="', 'FOO', '"'];
    }

    #[DataProvider('singleAssignments')]
    public function testParsesSingleAssignment(string $line, string $key, string $expected): void
    {
        $this->assertParsesTo($line . "\n", [$key => $expected]);
    }

    public function testExportPrefixDoesNotLeaveExportKey(): void
    {
        $env = $this->load("export FOO=bar\n");

        self::assertSame('', $env->get('export FOO'));
        self::assertSame('', $env->get('export'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function skippedLines(): iterable
    {
        yield 'comment' => ['# SKIP=1'];
        yield 'indented comment' => ['    # SKIP=1'];
        yield 'tab indented comment' => ["\t# SKIP=1"];
        yield 'comment without space' => ['#SKIP=1'];
        yield 'line without equals' => ['SKIP'];
    }

    #[DataProvider('skippedLines')]
    public function testSkipsNonAssignmentLines(string $line): void
    {
        $env = $this->load("BEFORE=a\n$line\nAFTER=b\n");

        self::assertSame('', $env->get('SKIP'));
        self::assertSame('', $env->get('# SKIP'));
        self::assertSame('', $env->get('#SKIP'));
        self::assertSame('a', $env->get('BEFORE'));
        self::assertSame('b', $env->get('AFTER'));
    }

    public function testLaterDuplicateKeyWins(): void
    {
        $this->assertParsesTo("FOO=first\nFOO=second\n", ['FOO' => 'second']);
    }

    public function testDuplicateKeysDifferingByCaseLastWins(): void
    {
        $this->assertParsesTo("FOO=first\nfoo=second\n", ['FOO' => 'second']);
    }

    public function testExportedAndPlainDuplicateLastWins(): void
    {
        $this->assertParsesTo("export FOO=first\nFOO=second\n", ['FOO' => 'second']);
    }

    // ---------------------------------------------------------------------
    // multi-line values
    // ---------------------------------------------------------------------

    public function testMultiLineDoubleQuotedValue(): void
    {
        $this->assertParsesTo(
            "BEFORE=a\nCERT=\"line one\nline two\nline three\"\nAFTER=b\n",
            ['BEFORE' => 'a', 'CERT' => "line one\nline two\nline three", 'AFTER' => 'b'],
        );
    }

    public function testMultiLineSingleQuotedValue(): void
    {
        $this->assertParsesTo("KEY='one\ntwo'\nNEXT=x\n", ['KEY' => "one\ntwo", 'NEXT' => 'x']);
    }

    public function testMultiLineKeepsBlankAndCommentLinesAndIndentation(): void
    {
        $this->assertParsesTo(
            "KEY=\"first\n\n# not a comment\n    indented\nOTHER=not a key\nlast\"\n",
            ['KEY' => "first\n\n# not a comment\n    indented\nOTHER=not a key\nlast", 'OTHER' => ''],
        );
    }

    public function testMultiLineKeepsTrailingWhitespaceOfContinuationLines(): void
    {
        $this->assertParsesTo("KEY=\"a\nb  \n  c\"\n", ['KEY' => "a\nb  \n  c"]);
    }

    public function testMultiLineStartingWithNewline(): void
    {
        $this->assertParsesTo("KEY=\"\nbody\n\"\n", ['KEY' => "\nbody\n"]);
    }

    public function testMultiLineDropsTextAfterClosingQuote(): void
    {
        $this->assertParsesTo("KEY=\"a\nb\" # trailing comment\nNEXT=1\n", ['KEY' => "a\nb", 'NEXT' => '1']);
    }

    public function testMultiLineUnescapesQuotesAndBackslashes(): void
    {
        $this->assertParsesTo("KEY=\"say \\\"hi\\\"\nC:\\\\dir \\n\"\n", ['KEY' => "say \"hi\"\nC:\\dir \\n"]);
    }

    public function testMultiLineEscapedQuoteDoesNotClose(): void
    {
        $this->assertParsesTo("KEY=\"a\\\"\nb\"\n", ['KEY' => "a\"\nb"]);
    }

    public function testMultiLineOtherQuoteTypeDoesNotClose(): void
    {
        $this->assertParsesTo("KEY='a\n\"b\"\nc'\nNEXT=1\n", ['KEY' => "a\n\"b\"\nc", 'NEXT' => '1']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function multiLineEndings(): iterable
    {
        yield 'CRLF' => ["\r\n"];
        yield 'CR' => ["\r"];
    }

    #[DataProvider('multiLineEndings')]
    public function testMultiLineJoinsWithLfRegardlessOfFileLineEnding(string $eol): void
    {
        $this->assertParsesTo(
            implode($eol, ['KEY="one', 'two', 'three"', 'NEXT=1']),
            ['KEY' => "one\ntwo\nthree", 'NEXT' => '1'],
        );
    }

    public function testConsecutiveMultiLineValues(): void
    {
        $this->assertParsesTo(
            "A=\"1\n2\"\nB='3\n4'\nC=5\n",
            ['A' => "1\n2", 'B' => "3\n4", 'C' => '5'],
        );
    }

    public function testExportedMultiLineValue(): void
    {
        $this->assertParsesTo("export KEY=\"a\nb\"\n", ['KEY' => "a\nb"]);
    }

    public function testUnclosedQuoteAtEndOfFileFallsBackToUnquotedLine(): void
    {
        $this->assertParsesTo(
            "KEY=\"never closed\nOTHER=value\n# comment\n",
            ['KEY' => '"never closed', 'OTHER' => 'value'],
        );
    }

    public function testUnclosedQuoteFallbackStripsInlineComment(): void
    {
        $this->assertParsesTo("KEY=\"open # note\nOTHER=1\n", ['KEY' => '"open', 'OTHER' => '1']);
    }

    /**
     * Documented caveat: an unclosed quote pairs with the opening quote of a later quoted value.
     */
    public function testUnclosedQuoteSwallowsLinesUntilALaterQuote(): void
    {
        $this->assertParsesTo(
            "A=\"abc\nB=x\nC=\"y\"\nD=z\n",
            ['A' => "abc\nB=x\nC=", 'B' => '', 'C' => '', 'D' => 'z'],
        );
    }

    // ---------------------------------------------------------------------
    // full file
    // ---------------------------------------------------------------------

    public function testParsesFixtureFile(): void
    {
        $env = (new EnvLoader(__DIR__ . '/fixtures/sample.env'))->getLines();

        self::assertSame('readenv', $env->get('APP_NAME'));
        self::assertSame('readenv', $env->get('app.name'));
        self::assertSame('8080', $env->get('port'));
        self::assertSame('true', $env->get('DEBUG'));
        self::assertSame('pass#word', $env->get('PASSWORD'));
        self::assertSame('Hello, world', $env->get('GREETING'));
        self::assertSame("it's here", $env->get('SINGLE'));
        self::assertSame('a # b', $env->get('HASHED'));
        self::assertSame('C:\\Program Files\\App', $env->get('WIN_PATH'));
        self::assertSame('He said "hi"', $env->get('ESCAPED'));
        self::assertSame('exported', $env->get('EXPORTED'));
        self::assertSame("-----BEGIN KEY-----\nabc123\n\ndef456\n-----END KEY-----", $env->get('PRIVATE_KEY'));
        self::assertSame('after', $env->get('AFTER_MULTILINE'));
        self::assertSame('', $env->get('COMMENTED_OUT'));
        self::assertSame('', $env->get('NOT_DEFINED'));
    }
}
