<?php
/*
 *  Author: Aaron Sollman
 *  Email:  unclepong@gmail.com
 *  Date:   12/03/26
 *  Time:   22:38
*/


namespace Foamycastle\Readenv;

class EnvObject implements EnvObjectInterface
{
    public function __construct(private array $envLines)
    {
        $this->envLines = array_change_key_case($this->envLines);
    }

    /**
     * Return a value given a key that can either be in underscore format or dot format
     * @param string $envKey
     * @return string
     */
    public function get(string $envKey):string
    {
        //search for underscore key first
        $searchFor = strtolower($envKey);
        if (array_key_exists($searchFor, $this->envLines)) {
            return $this->envLines[$searchFor];
        }

        //underscore key was not found, search for dot key
        foreach ($this->envLines as $envKey => $envValue) {
            if (strtr($envKey,"_",".") === $searchFor) {
                return $envValue;
            }
        }
        return "";
    }
}