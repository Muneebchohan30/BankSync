
<?php
require_once __DIR__ . "/../includes/auth.php";
requireLogin();

require_once __DIR__ . "/../config/db.php";

// User information
$userRole = $_SESSION["user_role"];
$branchId = (int) $_SESSION["branch_id"];
$isHeadOffice = ($userRole === "HeadOffice");

$success = "";
$error = "";

// Success message after redirect
if (isset($_GET["success"]) && $_GET["success"] == "1") {
    $success = "Transaction completed successfully. Account balance has been updated.";
}

// Process Deposit and Withdrawal
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $accountId = (int)($_POST["account_id"] ?? 0);
    $type = $_POST["transaction_type"] ?? "";
    $amount = trim($_POST["amount"] ?? "");
    $description = trim($_POST["description"] ?? "");

    if ($accountId <= 0 || !in_array($type, ["Deposit", "Withdrawal"], true)) {

        $error = "Please select a valid account and transaction type.";

    } elseif (
        !preg_match('/^\d{1,10}(\.\d{1,2})?$/D', $amount) ||
        (float)$amount <= 0
    ) {

        $error = "Please enter a valid amount greater than zero.";

    } elseif (strlen($description) > 255) {

        $error = "Description must not exceed 255 characters.";

    } else {

        try {

            // Verify account, customer and branch permission
            $check = $conn->prepare(
                "SELECT a.account_id
                 FROM accounts a
                 INNER JOIN customers c
                    ON a.customer_id = c.customer_id
                 WHERE a.account_id = ?
                   AND a.status = 'Active'
                   AND c.status = 'Active'
                   AND (? = 1 OR c.branch_id = ?)"
            );

            $check->execute([
                $accountId,
                $isHeadOffice ? 1 : 0,
                $branchId
            ]);

            if (!$check->fetch()) {

                $error = "Account is not available or is inactive.";

            } else {

                // Insert transaction.
                // Existing MySQL trigger updates account balance automatically.
                $insert = $conn->prepare(
                    "INSERT INTO transactions
                    (account_id, transaction_type, amount, description)
                    VALUES (?, ?, ?, ?)"
                );

                $insert->execute([
                    $accountId,
                    $type,
                    $amount,
                    $description
                ]);

                // Prevent duplicate submission on refresh
                header("Location: transactions.php?success=1");
                exit;
            }

        } catch (PDOException $e) {

            error_log("BankSync transaction error: " . $e->getMessage());

            $dbError = $e->getMessage();

            if (strpos($dbError, "Insufficient account balance") !== false) {
                $error = "Insufficient account balance. Withdrawal cannot be completed.";
            } elseif (strpos($dbError, "Customer is inactive") !== false) {
                $error = "This customer's account is inactive.";
            } elseif (strpos($dbError, "Account is inactive") !== false) {
                $error = "This account is inactive.";
            } else {
                $error = "Transaction failed. Please check the account and try again.";
            }
        }
    }
}

// Fetch available active accounts
$accountSql = "
    SELECT
        a.account_id,
        a.account_number,
        a.balance,
        c.full_name
    FROM accounts a
    INNER JOIN customers c
        ON a.customer_id = c.customer_id
    WHERE a.status = 'Active'
      AND c.status = 'Active'
";

if (!$isHeadOffice) {
    $accountSql .= " AND c.branch_id = ?";
}

$accountSql .= " ORDER BY a.account_id";

$accountStmt = $conn->prepare($accountSql);

if ($isHeadOffice) {
    $accountStmt->execute();
} else {
    $accountStmt->execute([$branchId]);
}

$availableAccounts = $accountStmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch transactions according to user role
if ($isHeadOffice) {

    $sql = "SELECT
                t.transaction_id,
                c.full_name,
                a.account_number,
                t.transaction_type,
                t.amount,
                t.description,
                t.transaction_date
            FROM transactions t
            INNER JOIN accounts a
                ON t.account_id = a.account_id
            INNER JOIN customers c
                ON a.customer_id = c.customer_id
            ORDER BY t.transaction_date DESC,
                     t.transaction_id DESC";

    $stmt = $conn->query($sql);

} else {

    $sql = "SELECT
                t.transaction_id,
                c.full_name,
                a.account_number,
                t.transaction_type,
                t.amount,
                t.description,
                t.transaction_date
            FROM transactions t
            INNER JOIN accounts a
                ON t.account_id = a.account_id
            INNER JOIN customers c
                ON a.customer_id = c.customer_id
            WHERE c.branch_id = ?
            ORDER BY t.transaction_date DESC,
                     t.transaction_id DESC";

    $stmt = $conn->prepare($sql);
    $stmt->execute([$branchId]);
}

$transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Dynamic branch title
if ($isHeadOffice) {
    $pageTitle = "Head Office Transactions";
} elseif ($userRole === "Branch1") {
    $pageTitle = "Lahore Branch Transactions";
} else {
    $pageTitle = "Karachi Branch Transactions";
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>BankSync | Transactions</title>

    <link rel="stylesheet" href="../assets/style.css">

    <style>
        .transaction-form {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 18px;
            margin-top: 20px;
        }

        .transaction-form .form-group {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .transaction-form label {
            font-weight: 600;
        }

        .transaction-form input,
        .transaction-form select {
            width: 100%;
            padding: 12px;
            border: 1px solid #d7dfd9;
            border-radius: 8px;
            font-size: 14px;
            background: #fff;
        }

        .transaction-form .full-width {
            grid-column: 1 / -1;
        }

        .transaction-submit {
            padding: 13px 22px;
            border: none;
            border-radius: 8px;
            background: #176b43;
            color: white;
            font-weight: 600;
            cursor: pointer;
        }

        .transaction-submit:hover {
            background: #105333;
        }

        .transaction-message {
            padding: 13px 16px;
            margin-bottom: 18px;
            border-radius: 8px;
            font-weight: 500;
        }

        .transaction-success {
            background: #e7f7ed;
            color: #176b43;
        }

        .transaction-error {
            background: #fdeaea;
            color: #a52828;
        }

        .transaction-note {
            color: #64748b;
            font-size: 13px;
            margin-top: 12px;
        }

        @media (max-width: 650px) {
            .transaction-form {
                grid-template-columns: 1fr;
            }

            .transaction-form .full-width {
                grid-column: auto;
            }
        }
    </style>
</head>

<body class="dashboard-body">

    <aside class="sidebar">

        <div class="sidebar-logo">Bank<span>Sync</span></div>

        <p class="menu-heading">MAIN MENU</p>

        <a href="../dashboard.php" class="menu-link">▦ Dashboard</a>

        <a href="customers.php" class="menu-link">♙ Customers</a>

        <a href="accounts.php" class="menu-link">▣ Accounts</a>

        <a href="transactions.php" class="menu-link active">⇄ Transactions</a>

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
                <h2>Transaction Management</h2>
                <p><?php echo htmlspecialchars($pageTitle); ?></p>
            </div>
        </header>

        <section class="welcome-banner">

            <div>
                <p>BANKSYNC TRANSACTIONS</p>

                <h1>Transaction Management</h1>

                <span>
                    Manage deposits, withdrawals and transaction records.
                </span>
            </div>

            <div class="banner-icon">⇄</div>

        </section>

        <!-- Deposit and Withdrawal Form -->
        <section class="content-card">

            <div class="section-heading">
                <h3>New Transaction</h3>
                <span>Deposit / Withdrawal</span>
            </div>

            <?php if ($success): ?>
                <div class="transaction-message transaction-success">
                    <?php echo htmlspecialchars($success); ?>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="transaction-message transaction-error">
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php endif; ?>

            <?php if (count($availableAccounts) > 0): ?>

                <form method="POST" class="transaction-form">

                    <div class="form-group">
                        <label for="transaction_type">Transaction Type</label>

                        <select
                            name="transaction_type"
                            id="transaction_type"
                            required
                        >
                            <option value="">Select Type</option>
                            <option value="Deposit">Deposit</option>
                            <option value="Withdrawal">Withdrawal</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="account_id">Select Account</label>

                        <select name="account_id" id="account_id" required>

                            <option value="">Select Customer Account</option>

                            <?php foreach ($availableAccounts as $account): ?>

                                <option value="<?php echo (int)$account['account_id']; ?>">
                                    <?php
                                    echo htmlspecialchars(
                                        $account['full_name'] .
                                        " - " .
                                        $account['account_number'] .
                                        " (Rs. " .
                                        number_format((float)$account['balance'], 2) .
                                        ")"
                                    );
                                    ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="form-group">
                        <label for="amount">Amount (Rs.)</label>

                        <input
                            type="number"
                            name="amount"
                            id="amount"
                            min="0.01"
                            max="9999999999.99"
                            step="0.01"
                            placeholder="Enter amount"
                            required
                        >
                    </div>

                    <div class="form-group">
                        <label for="description">Description</label>

                        <input
                            type="text"
                            name="description"
                            id="description"
                            maxlength="255"
                            placeholder="Transaction details"
                        >
                    </div>

                    <div class="form-group full-width">

                        <button type="submit" class="transaction-submit">
                            Process Transaction
                        </button>

                    </div>

                </form>

                <p class="transaction-note">
                    Account balance will update automatically after a successful transaction.
                </p>

            <?php else: ?>

                <p>No active customer accounts are available for transactions.</p>

            <?php endif; ?>

        </section>

        <!-- Transaction History -->
        <section class="content-card">

            <div class="section-heading">

                <h3>
                    All Transactions (<?php echo count($transactions); ?>)
                </h3>

                <span>Live Database Records</span>

            </div>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>Transaction ID</th>
                            <th>Customer</th>
                            <th>Account Number</th>
                            <th>Type</th>
                            <th>Amount</th>
                            <th>Description</th>
                            <th>Date</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php if (count($transactions) > 0): ?>

                            <?php foreach ($transactions as $transaction): ?>

                                <tr>

                                    <td>
                                        <?php echo (int)$transaction['transaction_id']; ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($transaction['full_name']); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($transaction['account_number']); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($transaction['transaction_type']); ?>
                                    </td>

                                    <td>
                                        Rs. <?php echo number_format((float)$transaction['amount'], 2); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($transaction['description'] ?? ''); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($transaction['transaction_date']); ?>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="7">
                                    No transactions found.
                                </td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>

        <footer class="dashboard-footer">
            BankSync | Distributed Banking Management System | 2026
        </footer>

    </main>

</body>
</html>
