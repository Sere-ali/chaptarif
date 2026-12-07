<?php
$f = __DIR__ . '/../public' . strtok($_SERVER['REQUEST_URI'], '?');
if (is_file($f)) return false;
require __DIR__ . '/../public/index.php';
