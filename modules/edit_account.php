
<?php
require_once __DIR__ . "/../includes/auth.php";
requireLogin();

require_once __DIR__ . "/../config/db.php";

$error = "";

$userRole = $_SESSION["user_role"];
$branchId = (int) $_SESSION["branch_id"];

$isHeadOffice = ($userRole === "HeadOffice");

// Get account ID
$account_id = (int)($_GET["id"] ?? $_POST["account_id"] ?? 0);

if ($account_id <= 0) {
    die("Invalid Account ID");
}

// Fetch account according to user role
if ($isHeadOffice) {

    $stmt = $conn->prepare(
        "SELECT * FROM accounts WHERE account_id = ?"
    );

    $stmt->execute([$account_id]);

} else {

    $stmt = $conn->prepare(
        "SELECT a.*
         FROM accounts a
         INNER JOIN customers c
         ON a.customer_id = c.customer_id
         WHERE a.account_id = ?
         AND c.branch_id = ?"
    );

    $stmt->execute([$account_id, $branchId]);
}

$account = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$account) {
    http_response_code(403);
    die("Account not found or Access Denied.");
}

// Update account
// Update account securely
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $account_type = $_POST["account_type"] ?? "";
    $status = $_POST["status"] ?? "";

    if (
        !in_array($account_type, ["Savings", "Current"], true) ||
        !in_array($status, ["Active", "Inactive"], true)
    ) {

        $error = "Please enter valid account information.";

    } else {

        try {

            $update = $conn->prepare(
                "UPDATE accounts
                 SET account_type = ?,
                     status = ?
                 WHERE account_id = ?"
            );

            $update->execute([
                $account_type,
                $status,
                $account_id
            ]);

            header("Location: accounts.php?updated=1");
            exit;

        } catch (PDOException $e) {

            $error = "Account could not be updated.";

        }
    }
}



// Fetch customers according to user role
if ($isHeadOffice) {

    $customers = $conn->query(
        "SELECT customer_id, full_name
         FROM customers
         ORDER BY full_name"
    )->fetchAll(PDO::FETCH_ASSOC);

} else {

    $customerStmt = $conn->prepare(
        "SELECT customer_id, full_name
         FROM customers
         WHERE branch_id = ?
         ORDER BY full_name"
    );

    $customerStmt->execute([$branchId]);

    $customers = $customerStmt->fetchAll(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>BankSync | Edit Account</title>

    <link rel="stylesheet" href="../assets/style.css">

    <style>
        .edit-form {
            max-width: 650px;
            display: grid;
            gap: 15px;
        }

        .edit-form label {
            display: block;
            margin-bottom: 7px;
            font-weight: 600;
        }

        .edit-form input,
        .edit-form select {
            width: 100%;
            padding: 11px;
            border: 1px solid #ddd;
            border-radius: 7px;
            box-sizing: border-box;
        }

        .gold-btn {
            background: #c49a36;
            color: white;
            border: none;
            padding: 11px 18px;
            border-radius: 6px;
            cursor: pointer;
        }

        .back-btn {
            display: inline-block;
            margin-top: 15px;
            color: #263b57;
            text-decoration: none;
        }

        .error {
            background: #fdeaea;
            color: #a52828;
            padding: 12px;
            border-radius: 7px;
        }
    </style>
</head>

<body class="dashboard-body">

<aside class="sidebar">

    <div class="sidebar-logo">Bank<span>Sync</span></div>

    <p class="menu-heading">MAIN MENU</p>

    <a href="../dashboard.php" class="menu-link">▦ Dashboard</a>

    <a href="customers.php" class="menu-link">♙ Customers</a>

    <a href="accounts.php" class="menu-link active">▣ Accounts</a>

    <a href="transactions.php" class="menu-link">⇄ Transactions</a>

    <a href="transfers.php" class="menu-link">⇆ Transfers</a>

    <a href="branches.php" class="menu-link">⌂ Branches</a>

    <a href="reports.php" class="menu-link">▤ Reports</a>

    <div class="sidebar-bottom">
        <a href="../logout.php" class="menu-link">↪ Logout</a>
    </div>

</aside>

<main class="dashboard-main">

    <header class="dashboard-header">
        <div>
            <h2>Edit Account</h2>
            <p>Update bank account information</p>
        </div>
    </header>

    <section class="content-card">

        <h3>Edit Account #<?php echo $account_id; ?></h3>

        <?php if ($error): ?>

            <div class="error">
                <?php echo htmlspecialchars($error); ?>
            </div>

        <?php endif; ?>

        <form method="POST" class="edit-form">

            <input type="hidden"
                   name="account_id"
                   value="<?php echo $account_id; ?>">

                       <div>

                <label>Account Number</label>

                <input type="text"
                       value="<?php echo htmlspecialchars($account["account_number"]); ?>"
                       disabled>

            </div>

            <div>

                <label>Account Type</label>

                <select name="account_type" required>

                    <option value="Savings"
                        <?php echo $account["account_type"] === "Savings" ? "selected" : ""; ?>>
                        Savings
                    </option>

                    <option value="Current"
                        <?php echo $account["account_type"] === "Current" ? "selected" : ""; ?>>
                        Current
                    </option>

                </select>

            </div>

            <div>

                            <div>

                <label>Status</label>

                <select name="status" required>

                    <option value="Active"
                        <?php echo $account["status"] === "Active" ? "selected" : ""; ?>>
                        Active
                    </option>

                    <option value="Inactive"
                        <?php echo $account["status"] === "Inactive" ? "selected" : ""; ?>>
                        Inactive
                    </option>

                </select>

            </div>

            <button type="submit" class="gold-btn">
                Update Account
            </button>

        </form>

        <a href="accounts.php" class="back-btn">
            ← Back to Accounts
        </a>

    </section>

</main>

</body>
</html>
