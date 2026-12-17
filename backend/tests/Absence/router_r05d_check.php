<?php
declare(strict_types=1);
// Read-only check; no bootstrap, database or network access.
$expected = [
    'http_r04.php' => 'd6e565cde788a788e42627008d412b5d65d327511224f3666744e2e14d9ccfcd',
    'http_r04_router.php' => '63c61d24294a16a58a69136182fef0c3498c06c66bb99b6a67a39a905020c486',
 ];
$n = 0;
foreach ($expected as $file => $hash) {
    $path = __DIR__ . DIRECTORY_SEPARATOR . $file;
    $raw = is_file($path) ? file_get_contents($path) : false;
    if ($raw === false || !hash_equals($hash, hash('sha256', str_replace("\r\n", "\n", $raw)))) {
        fwrite(STDERR, "Source differs from validated R04-R1: $file; review required\n");
        exit(1);
    }
    echo 'OK ' . ++$n . ' R04-R1 source identity: ' . $file . PHP_EOL;
}
echo "$n checks passed\n";
