
<?php
require_once __DIR__ . "/includes/auth.php";
requireLogin();

require_once __DIR__ . "/config/db.php";

// =====================================
// LOGGED-IN USER INFORMATION
// =====================================

$userRole = $_SESSION["user_role"];
$branchId = (int) $_SESSION["branch_id"];
$adminName = $_SESSION["user_name"] ?? "Administrator";

if ($userRole === "HeadOffice") {

    $dashboardTitle = "Head Office Dashboard";
    $profileTitle = "Head Office Administrator";

} elseif ($userRole === "Branch1") {

    $dashboardTitle = "Lahore Branch Dashboard";
    $profileTitle = "Lahore Branch Administrator";

} elseif ($userRole === "Branch2") {

    $dashboardTitle = "Karachi Branch Dashboard";
    $profileTitle = "Karachi Branch Administrator";

} else {

    http_response_code(403);
    exit("Invalid User Role!");
}


// =====================================
// DEFAULT DASHBOARD VALUES
// =====================================

$totalCustomers = 0;
$totalAccounts = 0;
$totalBankBalance = 0;
$totalDeposits = 0;
$totalWithdrawals = 0;
$totalTransactions = 0;
$totalTransfers = 0;
$totalTransferCount = 0;

$recentTransactions = [];
$branches = [];


// =====================================
// HEAD OFFICE DASHBOARD
// =====================================

if ($userRole === "HeadOffice") {

    // Total customers
    $totalCustomers = $conn->query(
        "SELECT COUNT(*)
         FROM customers"
    )->fetchColumn();


    // Total accounts
    $totalAccounts = $conn->query(
        "SELECT COUNT(*)
         FROM accounts"
    )->fetchColumn();


    // Current balance of all accounts
    $totalBankBalance = $conn->query(
        "SELECT COALESCE(SUM(balance), 0)
         FROM accounts"
    )->fetchColumn();


    // Deposits, withdrawals and transaction count
    $transactionStats = $conn->query(
        "SELECT
            COALESCE(SUM(
                CASE
                    WHEN transaction_type = 'Deposit'
                    THEN amount ELSE 0
                END
            ), 0) AS deposits,

            COALESCE(SUM(
                CASE
                    WHEN transaction_type = 'Withdrawal'
                    THEN amount ELSE 0
                END
            ), 0) AS withdrawals,

            COUNT(*) AS total_transactions

         FROM transactions"
    )->fetch(PDO::FETCH_ASSOC);

    $totalDeposits = $transactionStats["deposits"];
    $totalWithdrawals = $transactionStats["withdrawals"];
    $totalTransactions = $transactionStats["total_transactions"];


    // Completed transfers
    $transferStats = $conn->query(
        "SELECT
            COALESCE(SUM(amount), 0) AS total_amount,
            COUNT(*) AS total_count
         FROM transfers
         WHERE status = 'Completed'"
    )->fetch(PDO::FETCH_ASSOC);

    $totalTransfers = $transferStats["total_amount"];
    $totalTransferCount = $transferStats["total_count"];


    // Recent transactions from all branches
    $recentTransactions = $conn->query(
        "SELECT
            c.full_name,
            t.transaction_type,
            t.amount,
            t.transaction_date

         FROM transactions t

         INNER JOIN accounts a
            ON t.account_id = a.account_id

         INNER JOIN customers c
            ON a.customer_id = c.customer_id

         ORDER BY t.transaction_date DESC
         LIMIT 5"
    )->fetchAll(PDO::FETCH_ASSOC);


    // Branch-wise current balances
    $branches = $conn->query(
        "SELECT
            b.branch_name,
            b.city,
            COALESCE(SUM(a.balance), 0) AS branch_balance

         FROM branches b

         LEFT JOIN customers c
            ON b.branch_id = c.branch_id

         LEFT JOIN accounts a
            ON c.customer_id = a.customer_id

         GROUP BY
            b.branch_id,
            b.branch_name,
            b.city

         ORDER BY b.branch_id"
    )->fetchAll(PDO::FETCH_ASSOC);

}


// =====================================
// BRANCH DASHBOARD
// =====================================

else {

    // Total customers of this branch
    $stmt = $conn->prepare(
        "SELECT COUNT(*)
         FROM customers
         WHERE branch_id = ?"
    );

    $stmt->execute([$branchId]);
    $totalCustomers = $stmt->fetchColumn();


    // Total accounts of this branch
    $stmt = $conn->prepare(
        "SELECT COUNT(*)

         FROM accounts a

         INNER JOIN customers c
            ON a.customer_id = c.customer_id

         WHERE c.branch_id = ?"
    );

    $stmt->execute([$branchId]);
    $totalAccounts = $stmt->fetchColumn();


    // Current balance of this branch
    $stmt = $conn->prepare(
        "SELECT COALESCE(SUM(a.balance), 0)

         FROM accounts a

         INNER JOIN customers c
            ON a.customer_id = c.customer_id

         WHERE c.branch_id = ?"
    );

    $stmt->execute([$branchId]);
    $totalBankBalance = $stmt->fetchColumn();


    // Deposits, withdrawals and transaction count
    $stmt = $conn->prepare(
        "SELECT
            COALESCE(SUM(
                CASE
                    WHEN t.transaction_type = 'Deposit'
                    THEN t.amount ELSE 0
                END
            ), 0) AS deposits,

            COALESCE(SUM(
                CASE
                    WHEN t.transaction_type = 'Withdrawal'
                    THEN t.amount ELSE 0
                END
            ), 0) AS withdrawals,

            COUNT(*) AS total_transactions

         FROM transactions t

         INNER JOIN accounts a
            ON t.account_id = a.account_id

         INNER JOIN customers c
            ON a.customer_id = c.customer_id

         WHERE c.branch_id = ?"
    );

    $stmt->execute([$branchId]);
    $transactionStats = $stmt->fetch(PDO::FETCH_ASSOC);

    $totalDeposits = $transactionStats["deposits"];
    $totalWithdrawals = $transactionStats["withdrawals"];
    $totalTransactions = $transactionStats["total_transactions"];


    // Completed transfers involving this branch
    // Sender OR receiver belongs to this branch.
    $stmt = $conn->prepare(
        "SELECT
            COALESCE(SUM(tr.amount), 0) AS total_amount,
            COUNT(*) AS total_count

         FROM transfers tr

         INNER JOIN accounts sender
            ON tr.from_account_id = sender.account_id

         INNER JOIN customers sender_customer
            ON sender.customer_id = sender_customer.customer_id

         INNER JOIN accounts receiver
            ON tr.to_account_id = receiver.account_id

         INNER JOIN customers receiver_customer
            ON receiver.customer_id = receiver_customer.customer_id

         WHERE tr.status = 'Completed'

         AND (
            sender_customer.branch_id = ?
            OR receiver_customer.branch_id = ?
         )"
    );

    $stmt->execute([$branchId, $branchId]);
    $transferStats = $stmt->fetch(PDO::FETCH_ASSOC);

    $totalTransfers = $transferStats["total_amount"];
    $totalTransferCount = $transferStats["total_count"];


    // Recent transactions of this branch only
    $stmt = $conn->prepare(
        "SELECT
            c.full_name,
            t.transaction_type,
            t.amount,
            t.transaction_date

         FROM transactions t

         INNER JOIN accounts a
            ON t.account_id = a.account_id

         INNER JOIN customers c
            ON a.customer_id = c.customer_id

         WHERE c.branch_id = ?

         ORDER BY t.transaction_date DESC
         LIMIT 5"
    );

    $stmt->execute([$branchId]);
    $recentTransactions = $stmt->fetchAll(PDO::FETCH_ASSOC);


    // Only this branch and its balance
    $stmt = $conn->prepare(
        "SELECT
            b.branch_name,
            b.city,
            COALESCE(SUM(a.balance), 0) AS branch_balance

         FROM branches b

         LEFT JOIN customers c
            ON b.branch_id = c.branch_id

         LEFT JOIN accounts a
            ON c.customer_id = a.customer_id

         WHERE b.branch_id = ?

         GROUP BY
            b.branch_id,
            b.branch_name,
            b.city"
    );

    $stmt->execute([$branchId]);
    $branches = $stmt->fetchAll(PDO::FETCH_ASSOC);

}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>
        BankSync | <?php echo htmlspecialchars($dashboardTitle); ?>
    </title>

    <link rel="stylesheet" href="assets/style.css">

</head>

<body class="dashboard-body">

    <aside class="sidebar">

        <div class="sidebar-logo">
            Bank<span>Sync</span>
        </div>

        <p class="menu-heading">MAIN MENU</p>

        <a href="dashboard.php" class="menu-link active">
            ▦ Dashboard
        </a>

        <a href="modules/customers.php" class="menu-link">
            ♙ Customers
        </a>

        <a href="modules/accounts.php" class="menu-link">
            ▣ Accounts
        </a>

        <a href="modules/transactions.php" class="menu-link">
            ⇄ Transactions
        </a>

        <a href="modules/transfers.php" class="menu-link">
            ⇆ Transfers
        </a>

        <a href="modules/branches.php" class="menu-link">
            ⌂ Branches
        </a>

        <a href="modules/reports.php" class="menu-link">
            ▤ Reports
        </a>

        <div class="sidebar-bottom">

            <a href="logout.php" class="menu-link">
                ↪ Logout
            </a>

        </div>

    </aside>


    <main class="dashboard-main">

        <header class="dashboard-header">

            <div>

                <h2>
                    <?php echo htmlspecialchars($dashboardTitle); ?>
                </h2>

                <p>
                    Welcome to BankSync Management System
                </p>

            </div>


            <div class="admin-profile">

                <div class="admin-avatar">
                    <?php
                    echo htmlspecialchars(
                        strtoupper(substr($adminName, 0, 1))
                    );
                    ?>
                </div>

                <div>

                    <strong>
                        <?php echo htmlspecialchars($adminName); ?>
                    </strong>

                    <p>
                        <?php echo htmlspecialchars($profileTitle); ?>
                    </p>

                </div>

            </div>

        </header>


        <section class="welcome-banner">

            <div>

                <p>WELCOME BACK!</p>

                <h1>
                    <?php echo htmlspecialchars($dashboardTitle); ?>
                </h1>

                <span>
                    Manage your banking operations from one place.
                </span>

            </div>

            <div class="banner-icon">
                ✦
            </div>

        </section>


        <!-- =====================================
             LIVE DASHBOARD STATISTICS
        ====================================== -->

        <section class="stats-grid">


            <div class="stat-card">

                <div class="stat-icon">♙</div>

                <p>Total Customers</p>

                <h2>
                    <?php echo number_format((int)$totalCustomers); ?>
                </h2>

                <span>Registered customers</span>

            </div>


            <div class="stat-card">

                <div class="stat-icon">▣</div>

                <p>Total Accounts</p>

                <h2>
                    <?php echo number_format((int)$totalAccounts); ?>
                </h2>

                <span>Registered bank accounts</span>

            </div>


            <div class="stat-card">

                <div class="stat-icon">🏦</div>

                <p>Current Bank Balance</p>

                <h2>
                    Rs. <?php echo number_format((float)$totalBankBalance, 2); ?>
                </h2>

                <span>Balance across all accounts</span>

            </div>


            <div class="stat-card">

                <div class="stat-icon">↑</div>

                <p>Total Deposits</p>

                <h2>
                    Rs. <?php echo number_format((float)$totalDeposits, 2); ?>
                </h2>

                <span>Recorded deposits</span>

            </div>


            <div class="stat-card">

                <div class="stat-icon">↓</div>

                <p>Total Withdrawals</p>

                <h2>
                    Rs. <?php echo number_format((float)$totalWithdrawals, 2); ?>
                </h2>

                <span>Recorded withdrawals</span>

            </div>


            <div class="stat-card">

                <div class="stat-icon">⇄</div>

                <p>Total Transactions</p>

                <h2>
                    <?php echo number_format((int)$totalTransactions); ?>
                </h2>

                <span>Deposits and withdrawals</span>

            </div>


            <div class="stat-card">

                <div class="stat-icon">⇆</div>

                <p>Completed Transfers</p>

                <h2>
                    Rs. <?php echo number_format((float)$totalTransfers, 2); ?>
                </h2>

                <span>
                    <?php echo number_format((int)$totalTransferCount); ?>
                    successful transfers
                </span>

            </div>


        </section>


        <!-- =====================================
             RECENT TRANSACTIONS AND BRANCHES
        ====================================== -->

        <section class="dashboard-content">


            <div class="content-card">

                <div class="section-heading">

                    <h3>Recent Deposits & Withdrawals</h3>

                    <a href="modules/transactions.php">
                        View All
                    </a>

                </div>


                <div class="table-wrapper">

                    <table>

                        <thead>

                            <tr>
                                <th>Customer</th>
                                <th>Type</th>
                                <th>Amount</th>
                                <th>Date</th>
                                <th>Status</th>
                            </tr>

                        </thead>


                        <tbody>

                            <?php if (count($recentTransactions) > 0): ?>

                                <?php foreach ($recentTransactions as $transaction): ?>

                                    <tr>

                                        <td>
                                            <?php
                                            echo htmlspecialchars(
                                                $transaction["full_name"]
                                            );
                                            ?>
                                        </td>

                                        <td>
                                            <?php
                                            echo htmlspecialchars(
                                                $transaction["transaction_type"]
                                            );
                                            ?>
                                        </td>

                                        <td>
                                            Rs.
                                            <?php
                                            echo number_format(
                                                (float)$transaction["amount"],
                                                2
                                            );
                                            ?>
                                        </td>

                                        <td>
                                            <?php
                                            echo htmlspecialchars(
                                                $transaction["transaction_date"]
                                            );
                                            ?>
                                        </td>

                                        <td>
                                            <span class="status success">
                                                Recorded
                                            </span>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <tr>
                                    <td colspan="5">
                                        No transactions found.
                                    </td>
                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

            </div>


            <div class="content-card branch-card">

                <h3>Bank Branches & Balances</h3>


                <?php foreach ($branches as $branch): ?>

                    <div class="branch-item">

                        <div class="branch-icon">
                            ⌂
                        </div>

                        <div>

                            <strong>
                                <?php
                                echo htmlspecialchars(
                                    $branch["branch_name"]
                                );
                                ?>
                            </strong>

                            <p>
                                <?php
                                echo htmlspecialchars(
                                    $branch["city"]
                                );
                                ?>
                            </p>

                            <p>
                                <strong>
                                    Rs.
                                    <?php
                                    echo number_format(
                                        (float)$branch["branch_balance"],
                                        2
                                    );
                                    ?>
                                </strong>
                            </p>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>


        </section>


        <footer class="dashboard-footer">

            BankSync | Distributed Banking Management System | 2026

        </footer>

    </main>

</body>

</html>
