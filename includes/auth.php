
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
function requireLogin() {

    if (!isset($_SESSION["user_id"])) {
        header("Location: /BankSync/login.php");
        exit;
    }

    if (
        !isset($_SESSION["user_role"]) ||
        !isset($_SESSION["branch_id"])
    ) {
        session_destroy();
        header("Location: /BankSync/login.php");
        exit;
    }
}

// Check user role
function requireRole($allowedRoles) {

    requireLogin();

    if (!in_array($_SESSION["user_role"], $allowedRoles)) {
        http_response_code(403);
        exit("Access Denied! You are not authorized.");
    }
}
