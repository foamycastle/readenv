<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/03/26
 *  Time:   22:13
*/


namespace Foamycastle\Readenv;

class Loader
{
    private const QUOTED = '/^(["\'])((?:\\\\.|(?!\1|\\\\).)*+)\1/s';
    private array $lines = [];

    /**
     * Read the env file and build the object
     * @param string $path
     */
    public function __construct(string $path)
    {
        //if path not found, exit
        if(!file_exists($path)) {
            $this->lines['Error']="Cannot parse '$path'. Path not found";
            return;
        }

        //read lines into file
        $this->lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        //if no lines exist, exit
        if(count($this->lines) === 0) {
            return;
        }

        $this->parseValues();
    }

    /**
     * Parse KEY=VALUE lines, skipping blank lines, comments and lines without '='.
     * Keys and values are trimmed, and one matching pair of surrounding quotes is removed from the value.
     * @return void
     */
    private function parseValues():void
    {
        $lines = [];
        foreach ($this->lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);

            //quoted value: take up to the closing quote, ignore anything after it (e.g. inline comment)
            if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'")
                && ($end = strpos($value, $value[0], 1)) !== false) {
                $value = substr($value, 1, $end - 1);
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
