
<?php
require_once __DIR__ . "/../config/db.php";

// Bank overview
$totalCustomers = $conn->query(
    "SELECT COUNT(*) FROM customers"
)->fetchColumn();

$totalAccounts = $conn->query(
    "SELECT COUNT(*) FROM accounts"
)->fetchColumn();

$totalDeposits = $conn->query(
    "SELECT COALESCE(SUM(amount), 0)
     FROM transactions
     WHERE transaction_type = 'Deposit'"
)->fetchColumn();

$totalWithdrawals = $conn->query(
    "SELECT COALESCE(SUM(amount), 0)
     FROM transactions
     WHERE transaction_type = 'Withdrawal'"
)->fetchColumn();

$totalTransfers = $conn->query(
    "SELECT COUNT(*) FROM transfers WHERE status = 'Completed'"
)->fetchColumn();

$totalTransferAmount = $conn->query(
    "SELECT COALESCE(SUM(amount), 0)
     FROM transfers WHERE status = 'Completed'"
)->fetchColumn();

$totalBalance = $conn->query(
    "SELECT COALESCE(SUM(balance), 0) FROM accounts"
)->fetchColumn();

// Branch-wise financial report
$branchSql = "
    SELECT
        b.branch_id,
        b.branch_name,
        b.city,

        (SELECT COUNT(*)
         FROM customers c
         WHERE c.branch_id = b.branch_id) AS total_customers,

        (SELECT COUNT(*)
         FROM accounts a
         INNER JOIN customers c ON c.customer_id = a.customer_id
         WHERE c.branch_id = b.branch_id) AS total_accounts,

        (SELECT COALESCE(SUM(a.balance), 0)
         FROM accounts a
         INNER JOIN customers c ON c.customer_id = a.customer_id
         WHERE c.branch_id = b.branch_id) AS current_balance,

        (SELECT COALESCE(SUM(t.amount), 0)
         FROM transactions t
         INNER JOIN accounts a ON a.account_id = t.account_id
         INNER JOIN customers c ON c.customer_id = a.customer_id
         WHERE c.branch_id = b.branch_id
         AND t.transaction_type = 'Deposit') AS deposits,

        (SELECT COALESCE(SUM(t.amount), 0)
         FROM transactions t
         INNER JOIN accounts a ON a.account_id = t.account_id
         INNER JOIN customers c ON c.customer_id = a.customer_id
         WHERE c.branch_id = b.branch_id
         AND t.transaction_type = 'Withdrawal') AS withdrawals,

        (SELECT COALESCE(SUM(tr.amount), 0)
         FROM transfers tr
         INNER JOIN accounts a ON a.account_id = tr.from_account_id
         INNER JOIN customers c ON c.customer_id = a.customer_id
         WHERE c.branch_id = b.branch_id
         AND tr.status = 'Completed') AS transfers_sent,

        (SELECT COALESCE(SUM(tr.amount), 0)
         FROM transfers tr
         INNER JOIN accounts a ON a.account_id = tr.to_account_id
         INNER JOIN customers c ON c.customer_id = a.customer_id
         WHERE c.branch_id = b.branch_id
         AND tr.status = 'Completed') AS transfers_received

    FROM branches b
    ORDER BY b.branch_id
";

$branchReports = $conn->query($branchSql)->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BankSync | Financial Reports</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>

<body class="dashboard-body">

<aside class="sidebar">
    <div class="sidebar-logo">Bank<span>Sync</span></div>

    <p class="menu-heading">MAIN MENU</p>

    <a href="../dashboard.php" class="menu-link">▦ Dashboard</a>
    <a href="customers.php" class="menu-link">♙ Customers</a>
    <a href="accounts.php" class="menu-link">▣ Accounts</a>
    <a href="transactions.php" class="menu-link">⇄ Transactions</a>
    <a href="transfers.php" class="menu-link">⇆ Transfers</a>
    <a href="branches.php" class="menu-link">⌂ Branches</a>
    <a href="reports.php" class="menu-link active">▤ Reports</a>

    <div class="sidebar-bottom">
        <a href="../logout.php" class="menu-link">↪ Logout</a>
    </div>
</aside>

<main class="dashboard-main">

    <header class="dashboard-header">
        <div>
            <h2>Financial Reports</h2>
            <p>Bank performance and branch-wise financial analysis</p>
        </div>
    </header>

    <section class="welcome-banner">
        <div>
            <p>BANKSYNC ANALYTICS</p>
            <h1>Financial Reports</h1>
            <span>Live financial data from the central database.</span>
        </div>
        <div class="banner-icon">▤</div>
    </section>

    <section class="content-card">
        <div class="section-heading">
            <h3>Overall Bank Performance</h3>
            <span>Live Database Statistics</span>
        </div>

        <div class="report-grid">

            <div class="report-box">
                <p>Total Customers</p>
                <h2><?php echo number_format((int)$totalCustomers); ?></h2>
            </div>

            <div class="report-box">
                <p>Total Accounts</p>
                <h2><?php echo number_format((int)$totalAccounts); ?></h2>
            </div>

            <div class="report-box">
                <p>Current Bank Balance</p>
                <h2>Rs. <?php echo number_format((float)$totalBalance, 2); ?></h2>
            </div>

            <div class="report-box">
                <p>Total Deposits</p>
                <h2>Rs. <?php echo number_format((float)$totalDeposits, 2); ?></h2>
            </div>

            <div class="report-box">
                <p>Total Withdrawals</p>
                <h2>Rs. <?php echo number_format((float)$totalWithdrawals, 2); ?></h2>
            </div>

            <div class="report-box">
                <p>Completed Transfers</p>
                <h2><?php echo number_format((int)$totalTransfers); ?></h2>
            </div>

            <div class="report-box">
                <p>Total Transfer Amount</p>
                <h2>Rs. <?php echo number_format((float)$totalTransferAmount, 2); ?></h2>
            </div>

        </div>
    </section>

    <section class="content-card">
        <div class="section-heading">
            <h3>Branch-wise Financial Performance</h3>
            <span>Branch Comparison Report</span>
        </div>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>Branch</th>
                        <th>City</th>
                        <th>Customers</th>
                        <th>Accounts</th>
                        <th>Current Balance</th>
                        <th>Deposits</th>
                        <th>Withdrawals</th>
                        <th>Transfers Sent</th>
                        <th>Transfers Received</th>
                    </tr>
                </thead>

                <tbody>
                    <?php foreach ($branchReports as $branch): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($branch['branch_name']); ?></td>
                            <td><?php echo htmlspecialchars($branch['city']); ?></td>
                            <td><?php echo (int)$branch['total_customers']; ?></td>
                            <td><?php echo (int)$branch['total_accounts']; ?></td>
                            <td>Rs. <?php echo number_format((float)$branch['current_balance'], 2); ?></td>
                            <td>Rs. <?php echo number_format((float)$branch['deposits'], 2); ?></td>
                            <td>Rs. <?php echo number_format((float)$branch['withdrawals'], 2); ?></td>
                            <td>Rs. <?php echo number_format((float)$branch['transfers_sent'], 2); ?></td>
                            <td>Rs. <?php echo number_format((float)$branch['transfers_received'], 2); ?></td>
                        </tr>
                    <?php endforeach; ?>

                    <?php if (count($branchReports) === 0): ?>
                        <tr>
                            <td colspan="9">No branch records found.</td>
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

<style>
.report-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 20px;
    margin-top: 20px;
}

.report-box {
    background: #fffdf8;
    border: 1px solid #eee3ce;
    border-radius: 12px;
    padding: 22px;
}

.report-box p {
    color: #777;
    margin: 0 0 12px;
    font-size: 14px;
}

.report-box h2 {
    color: #a77b28;
    font-size: 22px;
    margin: 0;
    overflow-wrap: anywhere;
}

.table-wrapper {
    overflow-x: auto;
}

.table-wrapper table {
    min-width: 1100px;
}

@media (max-width: 900px) {
    .report-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 550px) {
    .report-grid {
        grid-template-columns: 1fr;
    }
}
</style>

</body>
</html>
