<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/03/26
 *  Time:   22:13
*/


namespace Foamycastle\Readenv;

class Loader implements EnvLoaderInterface
{
    /**
     * quoted value: opening quote, then escaped chars or anything but the quote/backslash (newlines included), then closing quote
     */
    private const string QUOTED = '/^(["\'])((?:\\\\.|(?!\1|\\\\).)*+)\1/s';
    private array $lines = [];

    /**
     * Read the env file and build the object
     * @param string $path
     * @throws PathException
     */
    public function __construct(string $path)
    {

        if (!is_file($path) || !is_readable($path)) {
            throw new PathException($path);
        }

        //read lines into file (blank lines are kept: they can be part of a multi-line quoted value)
        $this->lines = preg_split('/\r\n|\r|\n/', file_get_contents($path));

        //if no lines exist, exit
        if(count($this->lines) === 0) {
            return;
        }

        $this->parseValues();
    }

    /**
     * Parse KEY=VALUE lines, skipping blank lines, comments and lines without '='.
     * Keys and values are trimmed, and one matching pair of surrounding quotes is removed from the value,
     * unescaping \" / \' (matching the quote type) and \\ inside it.
     * A quoted value without a closing quote on its own line continues onto the following lines
     * (joined with "\n", kept as written) until the closing quote is found.
     * @return void
     */
    private function parseValues():void
    {
        //quoted value: opening quote, then escaped chars or anything but the quote/backslash (newlines included), then closing quote
        $quoted = '/^(["\'])((?:\\\\.|(?!\1|\\\\).)*+)\1/s';

        $lines = [];
        $count = count($this->lines);
        for ($i = 0; $i < $count; $i++) {
            $line = trim($this->lines[$i]);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            //drop a shell-style "export " prefix (a key named "export" itself is left alone)
            $key = preg_replace('/^export\s+/', '', trim($key));
            $value = trim($value);

            //quoted value: take up to the first unescaped closing quote, ignore anything after it (e.g. inline comment)
            //inside the quotes, \" (or \' for single quotes) and \\ are unescaped; other backslashes are kept literally
            $matched = preg_match(self::QUOTED, $value, $match);

            //multi-line: an opening quote with no closing quote on this line pulls in the following lines
            if (!$matched && $value !== '' && ($value[0] === '"' || $value[0] === "'")) {
                $multi = $value;
                for ($j = $i + 1; $j < $count; $j++) {
                    $multi .= "\n" . $this->lines[$j];
                    if (preg_match(self::QUOTED, $multi, $match)) {
                        $matched = 1;
                        $i = $j; //continue parsing after the closing line
                        break;
                    }
                }
            }

            if ($matched) {
                $quote = $match[1];
                $value = preg_replace('/\\\\([\\\\' . $quote . '])/', '$1', $match[2]);
            } else {
                //unquoted value: '#' starts a comment only when preceded by whitespace
                $value = trim(preg_split('/\s#/', $value, 2)[0]);
            }


            $lines[$key] = $value;
        }
        $this->lines = $lines;
    }

    public function getLines():EnvObjectInterface
    {
        return new EnvObject($this->lines);
    }
}
