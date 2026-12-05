<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/03/26
 *  Time:   22:38
*/


namespace Foamycastle\Readenv;

interface EnvObjectInterface
{
    function get(string $key):string;
}