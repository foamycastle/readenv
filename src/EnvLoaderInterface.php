<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/04/26
 *  Time:   21:47
*/


namespace Foamycastle\Readenv;

interface EnvLoaderInterface
{
    function getLines():EnvObjectInterface;
}