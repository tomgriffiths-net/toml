<?php
/**
 * Reads and writes TOML 1.0 using the internal/toml library (BSD 3-Clause, see files/internal-toml/LICENSE.md).
 * Replaces the yosymfony_toml_container package, with the same methods.
 */
class toml{
    //public static function command($line):void{}
    public static function init():void{
        // internal/toml has no dependencies, so this small autoloader does the job of Composer's.
        spl_autoload_register(function(string $class):void{
            $prefix = 'Internal\\Toml\\';
            if(str_starts_with($class, $prefix)){
                $file = __DIR__ . '/files/internal-toml/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                if(is_file($file)){
                    require $file;
                }
            }
        });
    }

    /**
     * Parses TOML into a PHP array.
     *
     * Usage:
     * <code>
     *  $array = toml::parse('key = [1,2,3]');
     *  print_r($array);
     * </code>
     *
     * @param string $input A string containing TOML
     * @param bool $resultAsObject (optional) Returns tables as stdClass objects instead of arrays
     *
     * @return mixed The TOML converted to a PHP value, or false if it is not valid TOML. Dates are DateTimeImmutable objects.
     */
    public static function parse(string $input, bool $resultAsObject=false):mixed{
        try{
            $array = \Internal\Toml\Toml::parseToArray($input);
        }
        catch(\Internal\Toml\Exception\TomlException $e){
            mklog(0, 'Invalid TOML: ' . $e->getMessage());
            return false;
        }

        return $resultAsObject ? self::toObject($array) : $array;
    }

    /**
     * Parses a TOML file into a PHP array.
     *
     * Usage:
     * <code>
     *  $array = toml::parseFile('config.toml');
     *  print_r($array);
     * </code>
     *
     * @param string $filename The TOML file to read
     * @param bool $resultAsObject (optional) Returns tables as stdClass objects instead of arrays
     *
     * @return mixed The TOML converted to a PHP value, or false if the file can't be read or is not valid TOML
     */
    public static function parseFile(string $filename, bool $resultAsObject=false):mixed{
        if(!is_file($filename) || !is_readable($filename)){
            return false;
        }

        $input = file_get_contents($filename);
        if(!is_string($input)){
            return false;
        }

        return self::parse($input, $resultAsObject);
    }

    /**
     * Converts a PHP array into a TOML string.
     * Nested string-keyed arrays become tables, lists of string-keyed arrays become arrays of tables ([[name]]).
     * TOML has no null, so null values are left out.
     *
     * @param array $data The data, with string keys at the top level
     *
     * @return string The TOML, or an empty string if the data can't be written as TOML
     */
    public static function arrayToToml(array $data):string{
        try{
            return (string) \Internal\Toml\Toml::encode(self::withoutNulls($data));
        }
        catch(\Internal\Toml\Exception\TomlException|\InvalidArgumentException $e){
            mklog(2, 'Unable to convert to TOML: ' . $e->getMessage());
            return '';
        }
    }

    private static function withoutNulls(array $data):array{
        $isList = array_is_list($data);
        foreach($data as $key => $value){
            if($value === null){
                mklog(2, "TOML does not support null, leaving out $key");
                unset($data[$key]);
            }
            elseif(is_array($value)){
                $data[$key] = self::withoutNulls($value);
            }
        }
        return $isList ? array_values($data) : $data;
    }

    /**
     * Turns tables into stdClass objects and leaves arrays as arrays.
     * An empty table and an empty array look the same after parsing, both stay as empty arrays.
     */
    private static function toObject(array $data):array|\stdClass{
        foreach($data as $key => $value){
            if(is_array($value)){
                $data[$key] = self::toObject($value);
            }
        }
        return ($data === [] || array_is_list($data)) ? $data : (object) $data;
    }
}
