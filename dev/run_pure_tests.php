<?php
/**
 * Dev helper, not part of the plugin: runs the tests that need no Moodle database.
 * Usage: php dev/run_pure_tests.php [filter]
 * It provides tiny stand-ins for basic_testcase and moodle_exception. Tests that need
 * a real Moodle (advanced_testcase) are skipped. Real runs: use PHPUnit inside Moodle.
 *
 * @package    tool_configkeeper
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

define('MOODLE_INTERNAL', true);
error_reporting(E_ALL);
set_error_handler(function ($no, $str, $file, $line) {
    if (!(error_reporting() & $no)) {
        return true;
    }
    throw new ErrorException($str, 0, $no, $file, $line);
});

class moodle_exception extends Exception {
    public $debuginfo;
    public function __construct($errorcode, $module = '', $link = '', $a = null, $debuginfo = null) {
        $this->debuginfo = $debuginfo;
        parent::__construct($errorcode . ($a !== null ? ': ' . (is_scalar($a) ? $a : json_encode($a)) : ''));
    }
}

class AssertionFailed extends Exception {
}

abstract class basic_testcase {
    public ?string $expected = null;
    public static function setUpBeforeClass(): void {
    }
    public function expectException(string $class): void {
        $this->expected = $class;
    }
    public function expectExceptionMessage(string $message): void {
        $this->expected ??= Exception::class;
    }
    protected function fail(string $m = ''): void {
        throw new AssertionFailed($m ?: 'failed');
    }
    protected function ok($cond, $msg) {
        if (!$cond) {
            throw new AssertionFailed($msg);
        }
    }
    protected function d($v) {
        return json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    public function assertSame($e, $a, $m = '') {
        $this->ok($e === $a, "$m expected " . $this->d($e) . ' got ' . $this->d($a));
    }
    public function assertEquals($e, $a, $m = '') {
        $this->ok($e == $a, "$m expected " . $this->d($e) . ' got ' . $this->d($a));
    }
    public function assertNotEquals($e, $a, $m = '') {
        $this->ok($e != $a, "$m expected values to differ: " . $this->d($a));
    }
    public function assertTrue($a, $m = '') {
        $this->ok($a === true, "$m expected true");
    }
    public function assertFalse($a, $m = '') {
        $this->ok($a === false, "$m expected false");
    }
    public function assertNull($a, $m = '') {
        $this->ok($a === null, "$m expected null, got " . $this->d($a));
    }
    public function assertCount($n, $a, $m = '') {
        $this->ok(count($a) === $n, "$m expected count $n got " . count($a));
    }
    public function assertContains($n, $a, $m = '') {
        $this->ok(in_array($n, $a, true), "$m missing " . $this->d($n));
    }
    public function assertNotContains($n, $a, $m = '') {
        $this->ok(!in_array($n, $a, true), "$m should not contain " . $this->d($n));
    }
    public function assertArrayNotHasKey($k, $a, $m = '') {
        $this->ok(!array_key_exists($k, $a), "$m key $k present");
    }
    public function assertGreaterThan($e, $a, $m = '') {
        $this->ok($a > $e, "$m expected $a > $e");
    }
    public function assertStringContainsString($n, $h, $m = '') {
        $this->ok(strpos($h, $n) !== false, "$m '$n' not found in '" . substr($h, 0, 200) . "'");
    }
    public function assertStringNotContainsString($n, $h, $m = '') {
        $this->ok(strpos($h, $n) === false, "$m '$n' found");
    }
}

spl_autoload_register(function ($class) {
    $prefix = 'tool_configkeeper\\';
    if (strpos($class, $prefix) === 0) {
        $file = dirname(__DIR__) . '/classes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

$filter = $argv[1] ?? '';
$pass = $fail = $skip = 0;
foreach (glob(dirname(__DIR__) . '/tests/*_test.php') as $file) {
    $source = file_get_contents($file);
    if (strpos($source, 'advanced_testcase') !== false || strpos($source, 'provider_testcase') !== false) {
        echo 'SKIP  ' . basename($file) . " (needs a Moodle database)\n";
        $skip++;
        continue;
    }
    if ($filter !== '' && strpos($file, $filter) === false) {
        continue;
    }
    require_once $file;
    preg_match('/namespace\s+([^;]+);/', $source, $ns);
    preg_match('/class\s+(\w+)/', $source, $cn);
    $class = $ns[1] . '\\' . $cn[1];
    $class::setUpBeforeClass();
    foreach (get_class_methods($class) as $method) {
        if (strpos($method, 'test_') !== 0) {
            continue;
        }
        $sets = [[]];
        if (preg_match('/@dataProvider (\w+)/', (string) (new ReflectionMethod($class, $method))->getDocComment(), $provider)) {
            $sets = $class::{$provider[1]}();
        }
        foreach ($sets as $set) {
            $test = new $class();
            try {
                $test->$method(...array_values($set));
                if ($test->expected !== null) {
                    throw new AssertionFailed('expected ' . $test->expected);
                }
                $pass++;
            } catch (Throwable $e) {
                if ($test->expected !== null && $e instanceof $test->expected) {
                    $pass++;
                    continue;
                }
                $fail++;
                echo "FAIL  {$cn[1]}::$method\n      " . get_class($e) . ': ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
            }
        }
    }
}
echo "\n$pass passed, $fail failed, $skip file(s) skipped\n";
exit($fail ? 1 : 0);
