
<?php
require_once __DIR__ . "/../config/db.php";
require_once __DIR__ . "/../includes/auth.php";

requireLogin();

$success = "";
$error = "";

$userRole = $_SESSION["user_role"];
$userBranch = (int) $_SESSION["branch_id"];

$isHeadOffice = ($userRole === "HeadOffice");


// ==========================================
// GET ACTIVE SENDER ACCOUNTS
// Head Office: All accounts
// Branch users: Own branch accounts only
// ==========================================

$fromSql = "
    SELECT
        a.account_id,
        a.account_number,
        a.balance,
        c.full_name
    FROM accounts a
    JOIN customers c
        ON a.customer_id = c.customer_id
    WHERE a.status = 'Active'
";

if (!$isHeadOffice) {
    $fromSql .= " AND c.branch_id = :branch_id";
}

$fromSql .= " ORDER BY a.account_id";

$fromStmt = $conn->prepare($fromSql);

if (!$isHeadOffice) {
    $fromStmt->execute([
        "branch_id" => $userBranch
    ]);
} else {
    $fromStmt->execute();
}

$fromAccounts = $fromStmt->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// GET ACTIVE RECEIVER ACCOUNTS
// All branches can receive transfers
// ==========================================

$toSql = "
    SELECT
        a.account_id,
        a.account_number,
        c.full_name,
        c.branch_id
    FROM accounts a
    JOIN customers c
        ON a.customer_id = c.customer_id
    WHERE a.status = 'Active'
    ORDER BY a.account_id
";

$toAccounts = $conn->query($toSql)->fetchAll(PDO::FETCH_ASSOC);


// ==========================================
// HANDLE TRANSFER FORM
// ==========================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $from = (int)($_POST["from_account"] ?? 0);
    $to = (int)($_POST["to_account"] ?? 0);

    $amount = trim($_POST["amount"] ?? "");
    $description = trim($_POST["description"] ?? "");

    if ($from <= 0 || $to <= 0 || $from === $to) {

        $error = "Please select two different accounts.";

    } elseif (
        !is_numeric($amount) ||
        (float)$amount <= 0
    ) {

        $error = "Please enter a valid positive amount.";

    } elseif (strlen($description) > 255) {

        $error = "Description cannot exceed 255 characters.";

    } else {

        try {

            // Verify sender belongs to logged-in branch.
            $checkSql = "
                SELECT a.account_id
                FROM accounts a
                JOIN customers c
                    ON a.customer_id = c.customer_id
                WHERE a.account_id = ?
                  AND a.status = 'Active'
            ";

            $checkParams = [$from];

            if (!$isHeadOffice) {

                $checkSql .= " AND c.branch_id = ?";

                $checkParams[] = $userBranch;
            }

            $checkStmt = $conn->prepare($checkSql);

            $checkStmt->execute($checkParams);

            $sender = $checkStmt->fetch(PDO::FETCH_ASSOC);


            if (!$sender) {

                $error = "You can only transfer from your own branch account.";

            } else {

                // Verify receiver account.
                $receiverStmt = $conn->prepare("
                    SELECT account_id
                    FROM accounts
                    WHERE account_id = ?
                      AND status = 'Active'
                ");

                $receiverStmt->execute([$to]);

                $receiver = $receiverStmt->fetch(PDO::FETCH_ASSOC);


                if (!$receiver) {

                    $error = "Receiver account is not active or does not exist.";

                } else {

                    // Direct transfer without Head Office approval.
                    $stmt = $conn->prepare(
                        "CALL make_transfer(?, ?, ?, ?)"
                    );

                    $stmt->execute([
                        $from,
                        $to,
                        $amount,
                        $description
                    ]);

                    $stmt->closeCursor();

                    $success = "Transfer completed successfully!";
                }
            }

        } catch (PDOException $e) {

            $error = "Transfer failed: " . $e->getMessage();
        }
    }
}


// ==========================================
// GET TRANSFER HISTORY
// Head Office: All transfers
// Branch users: Transfers involving own branch
// ==========================================

$sql = "
    SELECT
        t.transfer_id,
        t.amount,
        t.description,
        t.transfer_date,
        t.status,

        fa.account_number AS from_account,
        fc.full_name AS from_customer,

        ta.account_number AS to_account,
        tc.full_name AS to_customer

    FROM transfers t

    JOIN accounts fa
        ON t.from_account_id = fa.account_id

    JOIN customers fc
        ON fa.customer_id = fc.customer_id

    JOIN accounts ta
        ON t.to_account_id = ta.account_id

    JOIN customers tc
        ON ta.customer_id = tc.customer_id
";

if (!$isHeadOffice) {

    $sql .= "
        WHERE fc.branch_id = :from_branch
           OR tc.branch_id = :to_branch
    ";
}

$sql .= " ORDER BY t.transfer_id DESC";

$transferStmt = $conn->prepare($sql);

if (!$isHeadOffice) {

    $transferStmt->execute([
        "from_branch" => $userBranch,
        "to_branch" => $userBranch
    ]);

} else {

    $transferStmt->execute();
}

$transfers = $transferStmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="en">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>BankSync - Fund Transfers</title>

<link rel="stylesheet" href="../assets/style.css">

<style>

/* MAIN PAGE */

body {
    margin: 0;
    padding: 0;
}

.dashboard-container {
    display: flex !important;
    flex-direction: row !important;
    align-items: stretch !important;
    width: 100% !important;
    min-height: 100vh;
}


/* SIDEBAR */

.sidebar {
    width: 250px !important;
    min-width: 250px !important;
    flex: 0 0 250px !important;

    display: flex !important;
    flex-direction: column !important;

    position: relative !important;
    box-sizing: border-box;
}

.sidebar nav {
    display: flex !important;
    flex-direction: column !important;
    align-items: stretch !important;
    gap: 8px !important;
    width: 100%;
}

.sidebar nav .menu-link {
    display: block !important;
    width: 100% !important;
    box-sizing: border-box;
    text-decoration: none;
}


/* MAIN CONTENT */

.main-content {
    flex: 1 1 auto !important;
    min-width: 0 !important;
    padding: 30px !important;
    box-sizing: border-box;
}


/* TRANSFER FORM */

.transfer-form {
    width: 100%;
    max-width: 650px;

    padding: 28px;
    margin: 25px 0;

    background: #ffffff;
    border-radius: 12px;

    box-sizing: border-box;

    box-shadow: 0 3px 15px rgba(0,0,0,0.07);
}

.transfer-form h2 {
    margin-top: 0;
    margin-bottom: 20px;
}


/* FORM FIELDS */

.transfer-form form {
    display: flex !important;
    flex-direction: column !important;
    align-items: stretch !important;
    gap: 0 !important;
    width: 100%;
}

.transfer-form label {
    display: block !important;
    width: 100%;

    margin: 15px 0 8px;

    font-weight: 600;
    color: #333333;
}

.transfer-form input,
.transfer-form select {
    display: block !important;

    width: 100% !important;
    max-width: 100% !important;

    min-height: 46px;

    padding: 12px 14px;

    border: 1px solid #dddddd;
    border-radius: 7px;

    background: #ffffff;

    box-sizing: border-box !important;
    font-size: 14px;
}

.transfer-form input:focus,
.transfer-form select:focus {
    outline: none;
    border-color: #b58a35;
}


/* TRANSFER BUTTON */

.transfer-form button {
    display: block;

    width: 100%;
    min-height: 46px;

    margin-top: 25px;
    padding: 12px 20px;

    background: #b58a35;
    color: white;

    border: none;
    border-radius: 7px;

    font-size: 15px;
    font-weight: bold;

    cursor: pointer;
}

.transfer-form button:hover {
    background: #96702b;
}


/* MESSAGES */

.message {
    max-width: 650px;
    width: 100%;

    padding: 14px;
    margin: 15px 0;

    border-radius: 7px;
    box-sizing: border-box;
}

.success {
    background: #e7f7ec;
    color: #176b35;
}

.error {
    background: #fdeaea;
    color: #a52222;
}


/* TRANSFER HISTORY */

.content-card {
    width: 100%;
    max-width: 100%;
    box-sizing: border-box;
}

.table-container {
    width: 100%;
    overflow-x: auto;
}

.table-container table {
    min-width: 950px;
    width: 100%;
    border-collapse: collapse;
}

.table-container th,
.table-container td {
    padding: 12px;
    text-align: left;
}


/* STATUS */

.status-completed {
    color: #176b35;
    font-weight: bold;
}

.status-other {
    color: #96702b;
    font-weight: bold;
}


/* RESPONSIVE DESIGN */

@media (max-width: 900px) {

    .sidebar {
        width: 210px !important;
        min-width: 210px !important;
        flex-basis: 210px !important;
    }

    .main-content {
        padding: 20px !important;
    }
}

@media (max-width: 650px) {

    .dashboard-container {
        flex-direction: column !important;
    }

    .sidebar {
        width: 100% !important;
        min-width: 100% !important;
        flex-basis: auto !important;
    }

    .sidebar nav {
        display: grid !important;
        grid-template-columns: repeat(2, 1fr);
    }

    .main-content {
        width: 100%;
        padding: 15px !important;
    }

    .transfer-form {
        padding: 18px;
    }
}

</style>

</head>

<body>

<div class="dashboard-container">

    <!-- SIDEBAR -->

    <aside class="sidebar">

        <h2>BankSync</h2>

        <p>Banking Management</p>

        <nav>

            <a href="../dashboard.php" class="menu-link">
                ▦ Dashboard
            </a>

            <a href="customers.php" class="menu-link">
                ♙ Customers
            </a>

            <a href="accounts.php" class="menu-link">
                ▣ Accounts
            </a>

            <a href="transactions.php" class="menu-link">
                ⇄ Transactions
            </a>

            <a href="transfers.php" class="menu-link active">
                ⇆ Transfers
            </a>

            <a href="branches.php" class="menu-link">
                ⌂ Branches
            </a>

            <a href="reports.php" class="menu-link">
                ▤ Reports
            </a>

        </nav>

    </aside>


    <!-- MAIN CONTENT -->

    <main class="main-content">

        <h1>Fund Transfers</h1>

        <p>
            Transfer funds between active bank accounts.
            Transfers are completed directly without approval.
        </p>


        <!-- SUCCESS MESSAGE -->

        <?php if ($success): ?>

            <div class="message success">

                <?php echo htmlspecialchars($success); ?>

            </div>

        <?php endif; ?>


        <!-- ERROR MESSAGE -->

        <?php if ($error): ?>

            <div class="message error">

                <?php echo htmlspecialchars($error); ?>

            </div>

        <?php endif; ?>


        <!-- TRANSFER FORM -->

        <div class="transfer-form">

            <h2>New Fund Transfer</h2>

            <form method="POST">

                <!-- SENDER ACCOUNT -->

                <label>From Account</label>

                <select name="from_account" required>

                    <option value="">
                        Select sender account
                    </option>

                    <?php foreach ($fromAccounts as $account): ?>

                        <option value="<?php echo (int)$account["account_id"]; ?>">

                            <?php

                            echo htmlspecialchars(
                                $account["full_name"] .
                                " - " .
                                $account["account_number"] .
                                " (Rs. " .
                                number_format((float)$account["balance"], 2) .
                                ")"
                            );

                            ?>

                        </option>

                    <?php endforeach; ?>

                </select>


                <!-- RECEIVER ACCOUNT -->

                <label>To Account</label>

                <select name="to_account" required>

                    <option value="">
                        Select receiver account
                    </option>

                    <?php foreach ($toAccounts as $account): ?>

                        <option value="<?php echo (int)$account["account_id"]; ?>">

                            <?php

                            echo htmlspecialchars(
                                $account["full_name"] .
                                " - " .
                                $account["account_number"] .
                                " (Branch ID: " .
                                $account["branch_id"] .
                                ")"
                            );

                            ?>

                        </option>

                    <?php endforeach; ?>

                </select>


                <!-- AMOUNT -->

                <label>Transfer Amount (Rs.)</label>

                <input
                    type="number"
                    name="amount"
                    min="0.01"
                    step="0.01"
                    placeholder="Enter amount"
                    required
                >


                <!-- DESCRIPTION -->

                <label>Description</label>

                <input
                    type="text"
                    name="description"
                    maxlength="255"
                    placeholder="Enter transfer description"
                >


                <!-- BUTTON -->

                <button type="submit">
                    Transfer Funds
                </button>

            </form>

        </div>


        <!-- TRANSFER HISTORY -->

        <div class="content-card">

            <h2>
                Transfer Records
                (<?php echo count($transfers); ?>)
            </h2>

            <div class="table-container">

                <table>

                    <thead>

                        <tr>

                            <th>ID</th>

                            <th>From Customer</th>

                            <th>From Account</th>

                            <th>To Customer</th>

                            <th>To Account</th>

                            <th>Amount</th>

                            <th>Description</th>

                            <th>Date</th>

                            <th>Status</th>

                        </tr>

                    </thead>


                    <tbody>

                    <?php if ($transfers): ?>

                        <?php foreach ($transfers as $transfer): ?>

                            <tr>

                                <td>
                                    <?php
                                    echo (int)$transfer["transfer_id"];
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars($transfer["from_customer"]);
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars($transfer["from_account"]);
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars($transfer["to_customer"]);
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars($transfer["to_account"]);
                                    ?>
                                </td>

                                <td>
                                    Rs.
                                    <?php
                                    echo number_format(
                                        (float)$transfer["amount"],
                                        2
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars(
                                        $transfer["description"] ?? ""
                                    );
                                    ?>
                                </td>

                                <td>
                                    <?php
                                    echo htmlspecialchars($transfer["transfer_date"]);
                                    ?>
                                </td>

                                <td>

                                    <?php if ($transfer["status"] === "Completed"): ?>

                                        <span class="status-completed">
                                            Completed
                                        </span>

                                    <?php else: ?>

                                        <span class="status-other">
                                            <?php
                                            echo htmlspecialchars($transfer["status"]);
                                            ?>
                                        </span>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="9">
                                No transfer records found.
                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </main>

</div>

</body>
</html>
