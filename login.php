
<?php
session_start();
require_once __DIR__ . "/config/db.php";

$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $password = $_POST["password"] ?? "";

    $sql = "SELECT
                user_id,
                branch_id,
                full_name,
                email,
                password,
                role
            FROM users
            WHERE email = ?
            AND status = 'Active'
            LIMIT 1";

    $stmt = $conn->prepare($sql);
    $stmt->execute([$email]);

    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user["password"])) {

        session_regenerate_id(true);

        $_SESSION["user_id"] = $user["user_id"];
        $_SESSION["branch_id"] = $user["branch_id"];
        $_SESSION["user_name"] = $user["full_name"];
        $_SESSION["user_email"] = $user["email"];
        $_SESSION["user_role"] = $user["role"];

        header("Location: dashboard.php");
        exit;

    } else {
        $error = "Invalid email or password!";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BankSync | Login</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>

<header class="navbar">
    <div class="logo">Bank<span>Sync</span></div>
    <a href="index.php" class="login-btn">Back to Home</a>
</header>

<section class="login-section">

    <div class="login-card">

        <div class="login-logo">BankSync</div>

        <h1>Welcome Back</h1>

        <p class="login-subtitle">
            Sign in to your BankSync account
        </p>

        <?php if ($error): ?>
            <p style="color:red; text-align:center;">
                <?php echo htmlspecialchars($error); ?>
            </p>
        <?php endif; ?>

        <form method="POST" action="login.php">

            <label>Email Address</label>
            <input
                type="email"
                name="email"
                placeholder="Enter your email"
                required
            >

            <label>Password</label>
            <input
                type="password"
                name="password"
                placeholder="Enter your password"
                required
            >

            <button type="submit" class="login-submit">
                Login to Account
            </button>

        </form>

        <p class="login-footer">
            BankSync | Distributed Banking Management System
        </p>

    </div>

</section>

</body>
</html>
