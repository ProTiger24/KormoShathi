<?php
require_once 'config/database.php';
$db = (new Database())->getConnection();
if ($db) {
    echo "✅ Successfully connected using Database class!";
} else {
    echo "❌ Failed to connect using Database class.";
}
