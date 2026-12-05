<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/04/26
 *  Time:   21:51
*/


namespace Foamycastle\Readenv;

class PathException extends \Exception
{
    public function __construct(string $path)
    {
        parent::__construct("Path to '$path' not found");
    }
}