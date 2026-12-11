
<?php
require_once __DIR__ . "/../config/db.php";

// Fetch all branches
$sql = "SELECT
            branch_id,
            branch_name,
            city,
            branch_code
        FROM branches
        ORDER BY branch_id DESC";

$branches = $conn->query($sql)->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>BankSync | Branches</title>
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
        <a href="branches.php" class="menu-link active">⌂ Branches</a>
        <a href="reports.php" class="menu-link">▤ Reports</a>

        <div class="sidebar-bottom">
            <a href="../logout.php" class="menu-link">↪ Logout</a>
        </div>

    </aside>

    <main class="dashboard-main">

        <header class="dashboard-header">
            <div>
                <h2>Branch Management</h2>
                <p>View all registered bank branches</p>
            </div>
        </header>

        <section class="welcome-banner">
            <div>
                <p>BANKSYNC BRANCHES</p>
                <h1>Branch Records</h1>
                <span>All branch information from the central database.</span>
            </div>
            <div class="banner-icon">⌂</div>
        </section>

        <section class="content-card">

            <div class="section-heading">
                <h3>All Branches (<?php echo count($branches); ?>)</h3>
                <span>Live Database Records</span>
            </div>

            <div class="table-wrapper">

                <table>
                    <thead>
                        <tr>
                            <th>Branch ID</th>
                            <th>Branch Name</th>
                            <th>City</th>
                            <th>Branch Code</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php if (count($branches) > 0): ?>

                            <?php foreach ($branches as $branch): ?>

                                <tr>
                                    <td>
                                        <?php echo (int)$branch['branch_id']; ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($branch['branch_name']); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($branch['city']); ?>
                                    </td>

                                    <td>
                                        <?php echo htmlspecialchars($branch['branch_code']); ?>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="4">No branches found.</td>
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
