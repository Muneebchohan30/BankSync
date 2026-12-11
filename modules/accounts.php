
<?php
require_once __DIR__ . "/../includes/auth.php";
requireLogin();

require_once __DIR__ . "/../config/db.php";

$message = "";
$error = "";

$userRole = $_SESSION["user_role"];
$branchId = (int)$_SESSION["branch_id"];
$isHeadOffice = ($userRole === "HeadOffice");

// Handle Add Account and Account Status Changes
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $action = $_POST["action"] ?? "";

    // ADD NEW ACCOUNT
    if ($action === "add") {

        $customer_id = (int)($_POST["customer_id"] ?? 0);
        $account_number = trim($_POST["account_number"] ?? "");
        $account_type = $_POST["account_type"] ?? "";
        $balanceInput = trim($_POST["balance"] ?? "0");
        $status = $_POST["status"] ?? "Active";

        if (
            $customer_id <= 0 ||
            $account_number === "" ||
            !in_array($account_type, ["Savings", "Current"], true) ||
            !preg_match('/^\d{1,10}(\.\d{1,2})?$/D', $balanceInput) ||
            !in_array($status, ["Active", "Inactive"], true)
        ) {

            $error = "Please enter valid account information.";

        } else {

            try {

                if ($isHeadOffice) {
                    $stmt = $conn->prepare(
                        "SELECT customer_id FROM customers
                         WHERE customer_id = ? AND status = 'Active'"
                    );
                    $stmt->execute([$customer_id]);

                } else {
                    $stmt = $conn->prepare(
                        "SELECT customer_id FROM customers
                         WHERE customer_id = ?
                         AND branch_id = ?
                         AND status = 'Active'"
                    );
                    $stmt->execute([$customer_id, $branchId]);
                }

                if (!$stmt->fetch()) {

                    $error = "Customer not found, inactive, or access denied.";

                } else {

                    $stmt = $conn->prepare(
                        "INSERT INTO accounts
                        (customer_id, account_number, account_type, balance, status)
                        VALUES (?, ?, ?, ?, ?)"
                    );

                    $stmt->execute([
                        $customer_id,
                        $account_number,
                        $account_type,
                        $balanceInput,
                        $status
                    ]);

                    header("Location: accounts.php?added=1");
                    exit;
                }

            } catch (PDOException $e) {
                error_log("BankSync account error: " . $e->getMessage());
                $error = "Account could not be added. Check the account number.";
            }
        }
    }

    // ACTIVATE / DEACTIVATE ACCOUNT
    if ($action === "status") {

        $account_id = (int)($_POST["account_id"] ?? 0);
        $statusAction = $_POST["status_action"] ?? "";

        if (
            $account_id <= 0 ||
            !in_array($statusAction, ["activate", "deactivate"], true)
        ) {

            $error = "Invalid account status request.";

        } else {

            try {

                // Check account access and current status
                $sql = "
                    SELECT
                        a.account_id,
                        a.balance,
                        a.status,
                        c.status AS customer_status
                    FROM accounts a
                    INNER JOIN customers c
                        ON a.customer_id = c.customer_id
                    WHERE a.account_id = ?
                ";

                if (!$isHeadOffice) {
                    $sql .= " AND c.branch_id = ?";
                }

                $stmt = $conn->prepare($sql);

                if ($isHeadOffice) {
                    $stmt->execute([$account_id]);
                } else {
                    $stmt->execute([$account_id, $branchId]);
                }

                $accountData = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$accountData) {

                    $error = "Account not found or access denied.";

                } elseif ($statusAction === "deactivate") {

                    // Do not deactivate an account containing money
                    if ((float)$accountData["balance"] > 0) {

                        $error = "Account cannot be deactivated while its balance is greater than zero. Withdraw or transfer the remaining balance first.";

                    } elseif ($accountData["status"] === "Inactive") {

                        $error = "This account is already inactive.";

                    } else {

                        $updateSql = "
                            UPDATE accounts a
                            INNER JOIN customers c
                                ON a.customer_id = c.customer_id
                            SET a.status = 'Inactive'
                            WHERE a.account_id = ?
                        ";

                        if (!$isHeadOffice) {
                            $updateSql .= " AND c.branch_id = ?";
                        }

                        $updateStmt = $conn->prepare($updateSql);

                        if ($isHeadOffice) {
                            $updateStmt->execute([$account_id]);
                        } else {
                            $updateStmt->execute([$account_id, $branchId]);
                        }

                        if ($updateStmt->rowCount() > 0) {
                            header("Location: accounts.php?status_changed=deactivated");
                            exit;
                        } else {
                            $error = "Account status could not be changed.";
                        }
                    }

                } elseif ($statusAction === "activate") {

                    // An inactive customer cannot have an active account
                    if ($accountData["customer_status"] !== "Active") {

                        $error = "This account cannot be activated because its customer is inactive.";

                    } elseif ($accountData["status"] === "Active") {

                        $error = "This account is already active.";

                    } else {

                        $updateSql = "
                            UPDATE accounts a
                            INNER JOIN customers c
                                ON a.customer_id = c.customer_id
                            SET a.status = 'Active'
                            WHERE a.account_id = ?
                        ";

                        if (!$isHeadOffice) {
                            $updateSql .= " AND c.branch_id = ?";
                        }

                        $updateStmt = $conn->prepare($updateSql);

                        if ($isHeadOffice) {
                            $updateStmt->execute([$account_id]);
                        } else {
                            $updateStmt->execute([$account_id, $branchId]);
                        }

                        if ($updateStmt->rowCount() > 0) {
                            header("Location: accounts.php?status_changed=activated");
                            exit;
                        } else {
                            $error = "Account status could not be changed.";
                        }
                    }
                }

            } catch (PDOException $e) {
                error_log("BankSync account status error: " . $e->getMessage());
                $error = "Account status could not be changed.";
            }
        }
    }
}

// SUCCESS MESSAGES
if (isset($_GET["added"])) {
    $message = "New account added successfully!";
}

if (isset($_GET["updated"])) {
    $message = "Account updated successfully!";
}

if (isset($_GET["status_changed"])) {

    if ($_GET["status_changed"] === "deactivated") {
        $message = "Account deactivated successfully. Account history has been preserved.";
    }

    if ($_GET["status_changed"] === "activated") {
        $message = "Account activated successfully!";
    }
}

// FETCH ACTIVE CUSTOMERS
$customerSql = "
    SELECT customer_id, full_name
    FROM customers
    WHERE status = 'Active'
";

if (!$isHeadOffice) {
    $customerSql .= " AND branch_id = ?";
}

$customerSql .= " ORDER BY full_name";

$stmt = $conn->prepare($customerSql);

if ($isHeadOffice) {
    $stmt->execute();
} else {
    $stmt->execute([$branchId]);
}

$customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// FETCH ACCOUNTS WITH CUSTOMER TOTAL AND BRANCH NAME
$sql = "
    SELECT
        a.account_id,
        a.customer_id,
        a.account_number,
        a.account_type,
        a.balance,
        a.status,
        c.full_name,
        b.branch_name,

        (
            SELECT COALESCE(SUM(a2.balance), 0)
            FROM accounts a2
            WHERE a2.customer_id = c.customer_id
        ) AS customer_total_balance

    FROM accounts a

    INNER JOIN customers c
        ON a.customer_id = c.customer_id

    INNER JOIN branches b
        ON c.branch_id = b.branch_id
";

if (!$isHeadOffice) {
    $sql .= " WHERE c.branch_id = ?";
}

$sql .= " ORDER BY a.account_id DESC";

$stmt = $conn->prepare($sql);

if ($isHeadOffice) {
    $stmt->execute();
} else {
    $stmt->execute([$branchId]);
}

$accounts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// CALCULATE VISIBLE TOTAL BALANCE
$totalBankBalance = 0;
$totalAccounts = count($accounts);

foreach ($accounts as $account) {
    $totalBankBalance += (float)$account["balance"];
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>BankSync | Accounts</title>

    <link rel="stylesheet" href="../assets/style.css">

    <style>
        .account-form {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 15px;
            margin-bottom: 25px;
        }

        .account-form label {
            display: block;
            margin-bottom: 7px;
            font-weight: 600;
        }

        .account-form input,
        .account-form select {
            width: 100%;
            padding: 11px;
            border: 1px solid #ddd;
            border-radius: 7px;
            box-sizing: border-box;
        }

        .form-full {
            grid-column: 1 / -1;
        }

        .gold-btn,
        .edit-btn,
        .status-btn {
            border: none;
            padding: 9px 14px;
            border-radius: 6px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            font-size: 13px;
        }

        .gold-btn {
            background: #c49a36;
            color: white;
        }

        .edit-btn {
            background: #263b57;
            color: white;
        }

        .deactivate-btn {
            background: #c0392b;
            color: white;
        }

        .activate-btn {
            background: #218c53;
            color: white;
        }

        .message {
            background: #e8f7ed;
            color: #216b38;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 15px;
        }

        .error {
            background: #fdeaea;
            color: #a52828;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 15px;
        }

        .balance-summary {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }

        .balance-box {
            padding: 20px;
            background: #f0f7f2;
            border-radius: 10px;
        }

        .balance-box p {
            color: #52665a;
            margin: 0 0 8px;
        }

        .balance-box h2 {
            color: #176b43;
            margin: 0;
        }

        .customer-total {
            color: #176b43;
            font-weight: 700;
        }

        @media(max-width: 650px) {
            .account-form,
            .balance-summary {
                grid-template-columns: 1fr;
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
            <h2>Account Management</h2>
            <p>Manage registered bank accounts</p>
        </div>
    </header>

    <section class="welcome-banner">
        <div>
            <p>BANKSYNC ACCOUNTS</p>
            <h1>Account Records</h1>
            <span>Customer balances from the central database.</span>
        </div>

        <div class="banner-icon">▣</div>
    </section>

    <section class="content-card">

        <?php if ($message): ?>
            <div class="message">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="error">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <div class="balance-summary">

            <div class="balance-box">
                <p>
                    <?php echo $isHeadOffice ? "Total Bank Balance" : "Your Branch Total Balance"; ?>
                </p>

                <h2>
                    Rs. <?php echo number_format($totalBankBalance, 2); ?>
                </h2>
            </div>

            <div class="balance-box">
                <p>Total Accounts</p>
                <h2><?php echo $totalAccounts; ?></h2>
            </div>

        </div>

        <div class="section-heading">
            <h3>Add New Account</h3>
            <span>Account Registration</span>
        </div>

        <form method="POST" action="accounts.php" class="account-form">

            <input type="hidden" name="action" value="add">

            <div>
                <label>Customer</label>

                <select name="customer_id" required>
                    <option value="">Select Customer</option>

                    <?php foreach ($customers as $customer): ?>
                        <option value="<?php echo (int)$customer["customer_id"]; ?>">
                            <?php echo htmlspecialchars($customer["full_name"]); ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div>
                <label>Account Number</label>

                <input type="text"
                       name="account_number"
                       placeholder="Example: BS100004"
                       required>
            </div>

            <div>
                <label>Account Type</label>

                <select name="account_type" required>
                    <option value="">Select Type</option>
                    <option value="Savings">Savings</option>
                    <option value="Current">Current</option>
                </select>
            </div>

            <div>
                <label>Opening Balance (Rs.)</label>

                <input type="number"
                       name="balance"
                       min="0"
                       max="9999999999.99"
                       step="0.01"
                       value="0"
                       required>
            </div>

            <div>
                <label>Status</label>

                <select name="status" required>
                    <option value="Active">Active</option>
                    <option value="Inactive">Inactive</option>
                </select>
            </div>

            <div class="form-full">
                <button type="submit" class="gold-btn">
                    + Add Account
                </button>
            </div>

        </form>

    </section>

    <section class="content-card">

        <div class="section-heading">
            <h3>All Accounts (<?php echo count($accounts); ?>)</h3>
            <span>Live Database Records</span>
        </div>

        <div class="table-wrapper">

            <table>

                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Branch</th>
                        <th>Account Number</th>
                        <th>Account Type</th>
                        <th>This Account Balance</th>
                        <th>Customer Total Balance</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (count($accounts) > 0): ?>

                    <?php foreach ($accounts as $account): ?>

                        <tr>

                            <td>
                                <?php echo htmlspecialchars($account["full_name"]); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($account["branch_name"]); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($account["account_number"]); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($account["account_type"]); ?>
                            </td>

                            <td>
                                Rs. <?php echo number_format((float)$account["balance"], 2); ?>
                            </td>

                            <td class="customer-total">
                                Rs. <?php echo number_format((float)$account["customer_total_balance"], 2); ?>
                            </td>

                            <td>
                                <?php echo htmlspecialchars($account["status"]); ?>
                            </td>

                            <td>

                                <a class="edit-btn"
                                   href="edit_account.php?id=<?php echo (int)$account["account_id"]; ?>">
                                    Edit
                                </a>

                                <form method="POST"
                                      action="accounts.php"
                                      style="display:inline;"
                                      onsubmit="return confirm('<?php
                                          echo $account["status"] === "Active"
                                              ? "Deactivate this account? The account record and history will be preserved."
                                              : "Activate this account?";
                                      ?>');">

                                    <input type="hidden" name="action" value="status">

                                    <input type="hidden"
                                           name="account_id"
                                           value="<?php echo (int)$account["account_id"]; ?>">

                                    <?php if ($account["status"] === "Active"): ?>

                                        <input type="hidden"
                                               name="status_action"
                                               value="deactivate">

                                        <button type="submit"
                                                class="status-btn deactivate-btn">
                                            Deactivate
                                        </button>

                                    <?php else: ?>

                                        <input type="hidden"
                                               name="status_action"
                                               value="activate">

                                        <button type="submit"
                                                class="status-btn activate-btn">
                                            Activate
                                        </button>

                                    <?php endif; ?>

                                </form>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="8">No accounts found.</td>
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
