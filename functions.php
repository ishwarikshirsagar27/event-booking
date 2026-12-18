<?php

require_once "config.php";

function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}

function require_login() {

    if (!isset($_SESSION["user_id"])) {
        header("Location: index.php?page=login");
        exit;
    }
}

function csrf_token() {

    if (empty($_SESSION["csrf_token"])) {
        $_SESSION["csrf_token"] =
            bin2hex(random_bytes(32));
    }

    return $_SESSION["csrf_token"];
}

function verify_csrf() {

    $token = $_POST["csrf_token"] ?? "";

    if (!hash_equals(
        $_SESSION["csrf_token"] ?? "",
        $token
    )) {
        exit("Invalid Request!");
    }
}

?>
