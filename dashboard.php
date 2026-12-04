<?php
session_start();

if (!empty($_SESSION['admin_id'])) {
    header("Location: admin/dashboard.php");
    exit;
} elseif (!empty($_SESSION['voter_id'])) {
    header("Location: voter/dashboard.php");
    exit;
} else {
    header("Location: login.php");
    exit;
}
