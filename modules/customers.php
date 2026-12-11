
<?php
require_once __DIR__ . "/../includes/auth.php";
requireLogin();

require_once __DIR__ . "/../config/db.php";

$message = "";
$error = "";

$userRole = $_SESSION["user_role"];
$branchId = (int)$_SESSION["branch_id"];
$isHeadOffice = ($userRole === "HeadOffice");

// =====================================
// HANDLE CUSTOMER ACTIONS
// =====================================

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $action = $_POST["action"] ?? "";

    // =====================================
    // ACTIVATE / DEACTIVATE CUSTOMER
    // =====================================

    if ($action === "status") {

        $customerId = (int)($_POST["customer_id"] ?? 0);
        $statusAction = $_POST["status_action"] ?? "";

        if (
            $customerId <= 0 ||
            !in_array($statusAction, ["activate", "deactivate"], true)
        ) {

            $error = "Invalid customer status request!";

        } else {

            try {

                // Check customer access and current status
                $checkSql = "
                    SELECT customer_id, status
                    FROM customers
                    WHERE customer_id = ?
                ";

                if (!$isHeadOffice) {
                    $checkSql .= " AND branch_id = ?";
                }

                $checkStmt = $conn->prepare($checkSql);

                if ($isHeadOffice) {
                    $checkStmt->execute([$customerId]);
                } else {
                    $checkStmt->execute([$customerId, $branchId]);
                }

                $customer = $checkStmt->fetch(PDO::FETCH_ASSOC);

                if (!$customer) {

                    $error = "Customer not found or access denied!";

                } elseif ($statusAction === "deactivate") {

                    if ($customer["status"] === "Inactive") {

                        $error = "Customer is already inactive!";

                    } else {

                        // Customer cannot be deactivated if any account
                        // still contains money.
                        $updateSql = "
                            UPDATE customers
                            SET status = 'Inactive'
                            WHERE customer_id = ?
                              AND status = 'Active'
                              AND NOT EXISTS (
                                  SELECT 1
                                  FROM accounts a
                                  WHERE a.customer_id = ?
                                    AND COALESCE(a.balance, 0) > 0
                              )
                        ";

                        if (!$isHeadOffice) {
                            $updateSql .= " AND branch_id = ?";
                        }

                        $updateStmt = $conn->prepare($updateSql);

                        if ($isHeadOffice) {
                            $updateStmt->execute([
                                $customerId,
                                $customerId
                            ]);
                        } else {
                            $updateStmt->execute([
                                $customerId,
                                $customerId,
                                $branchId
                            ]);
                        }

                        if ($updateStmt->rowCount() > 0) {

                            header("Location: customers.php?status_changed=deactivated");
                            exit;

                        } else {

                            $error = "Customer cannot be deactivated because one or more accounts have a remaining balance. Withdraw or transfer the remaining balance first.";
                        }
                    }

                } elseif ($statusAction === "activate") {

                    if ($customer["status"] === "Active") {

                        $error = "Customer is already active!";

                    } else {

                        $updateSql = "
                            UPDATE customers
                            SET status = 'Active'
                            WHERE customer_id = ?
                              AND status = 'Inactive'
                        ";

                        if (!$isHeadOffice) {
                            $updateSql .= " AND branch_id = ?";
                        }

                        $updateStmt = $conn->prepare($updateSql);

                        if ($isHeadOffice) {
                            $updateStmt->execute([$customerId]);
                        } else {
                            $updateStmt->execute([$customerId, $branchId]);
                        }

                        if ($updateStmt->rowCount() > 0) {

                            header("Location: customers.php?status_changed=activated");
                            exit;

                        } else {

                            $error = "Customer status could not be changed!";
                        }
                    }
                }

            } catch (PDOException $e) {

                error_log("BankSync customer status error: " . $e->getMessage());
                $error = "Customer status could not be changed.";
            }
        }
    }

    // =====================================
    // ADD CUSTOMER
    // =====================================

    elseif ($action === "add") {

        $name = trim($_POST["full_name"] ?? "");
        $email = trim($_POST["email"] ?? "");
        $phone = trim($_POST["phone"] ?? "");
        $address = trim($_POST["address"] ?? "");

        if ($isHeadOffice) {
            $newBranchId = (int)($_POST["branch_id"] ?? 0);
        } else {
            $newBranchId = $branchId;
        }

        if (
            $name === "" ||
            $email === "" ||
            $phone === "" ||
            $address === "" ||
            $newBranchId <= 0
        ) {

            $error = "Please fill all fields!";

        } else {

            try {

                $checkBranch = $conn->prepare(
                    "SELECT COUNT(*)
                     FROM branches
                     WHERE branch_id = ?"
                );

                $checkBranch->execute([$newBranchId]);

                if (!$checkBranch->fetchColumn()) {

                    $error = "Invalid branch selected!";

                } else {

                    $sql = "
                        INSERT INTO customers
                        (full_name, email, phone, address, branch_id)
                        VALUES (?, ?, ?, ?, ?)
                    ";

                    $stmt = $conn->prepare($sql);

                    $stmt->execute([
                        $name,
                        $email,
                        $phone,
                        $address,
                        $newBranchId
                    ]);

                    header("Location: customers.php?added=1");
                    exit;
                }

            } catch (PDOException $e) {

                error_log("BankSync customer add error: " . $e->getMessage());
                $error = "Customer could not be added. Check email or database details.";
            }
        }
    }
}

// =====================================
// SUCCESS MESSAGES
// =====================================

if (isset($_GET["added"])) {
    $message = "Customer added successfully!";
}

if (isset($_GET["updated"])) {
    $message = "Customer updated successfully!";
}

if (isset($_GET["status_changed"])) {

    if ($_GET["status_changed"] === "deactivated") {
        $message = "Customer deactivated successfully. Customer records and banking history have been preserved.";
    }

    if ($_GET["status_changed"] === "activated") {
        $message = "Customer activated successfully!";
    }
}

// =====================================
// FETCH BRANCHES
// =====================================

if ($isHeadOffice) {

    $branches = $conn->query(
        "SELECT branch_id, branch_name
         FROM branches
         ORDER BY branch_name"
    )->fetchAll(PDO::FETCH_ASSOC);

} else {

    $stmt = $conn->prepare(
        "SELECT branch_id, branch_name
         FROM branches
         WHERE branch_id = ?"
    );

    $stmt->execute([$branchId]);

    $branches = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// =====================================
// FETCH CUSTOMERS
// =====================================

$sql = "
    SELECT
        c.customer_id,
        c.full_name,
        c.email,
        c.phone,
        c.address,
        c.status,
        b.branch_name
    FROM customers c
    LEFT JOIN branches b
        ON c.branch_id = b.branch_id
";

if (!$isHeadOffice) {
    $sql .= " WHERE c.branch_id = ?";
}

$sql .= " ORDER BY c.customer_id DESC";

$stmt = $conn->prepare($sql);

if ($isHeadOffice) {
    $stmt->execute();
} else {
    $stmt->execute([$branchId]);
}

$customers = $stmt->fetchAll(PDO::FETCH_ASSOC);

// =====================================
// PAGE TITLE
// =====================================

if ($userRole === "HeadOffice") {
    $pageTitle = "Head Office Customer Management";
} elseif ($userRole === "Branch1") {
    $pageTitle = "Lahore Customer Management";
} else {
    $pageTitle = "Karachi Customer Management";
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>BankSync | Customers</title>

    <link rel="stylesheet" href="../assets/style.css">

    <style>

        .add-customer-btn,
        .edit-btn,
        .status-btn {
            color: white;
            padding: 9px 14px;
            border-radius: 6px;
            text-decoration: none;
            display: inline-block;
            font-weight: bold;
            border: none;
            cursor: pointer;
            font-size: 13px;
        }

        .add-customer-btn,
        .edit-btn {
            background: #c69b45;
        }

        .deactivate-btn {
            background: #c0392b;
        }

        .activate-btn {
            background: #218c53;
        }

        .customer-form {
            background: white;
            padding: 22px;
            margin-bottom: 25px;
            border-radius: 10px;
            border: 1px solid #eee;
        }

        .customer-form input,
        .customer-form select {
            width: 100%;
            padding: 11px;
            margin: 7px 0 15px;
            border: 1px solid #ddd;
            border-radius: 6px;
            box-sizing: border-box;
        }

        .customer-form button {
            background: #c69b45;
            color: white;
            border: none;
            padding: 12px 22px;
            border-radius: 6px;
            cursor: pointer;
        }

        .success-message {
            background: #e8f7ed;
            color: #216b38;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 15px;
        }

        .error-message {
            background: #fdeaea;
            color: #a52828;
            padding: 12px;
            border-radius: 7px;
            margin-bottom: 15px;
        }

        .action-buttons {
            display: flex;
            gap: 7px;
            align-items: center;
            flex-wrap: wrap;
        }

        .action-buttons form {
            margin: 0;
        }

    </style>

</head>

<body class="dashboard-body">

<aside class="sidebar">

    <div class="sidebar-logo">Bank<span>Sync</span></div>

    <p class="menu-heading">MAIN MENU</p>

    <a href="../dashboard.php" class="menu-link">▦ Dashboard</a>
    <a href="customers.php" class="menu-link active">♙ Customers</a>
    <a href="accounts.php" class="menu-link">▣ Accounts</a>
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
            <h2><?php echo htmlspecialchars($pageTitle); ?></h2>
            <p>View and manage registered bank customers</p>
        </div>

    </header>

    <section class="welcome-banner">

        <div>

            <p>BANKSYNC CUSTOMERS</p>

            <h1>Customer Records</h1>

            <span>
                <?php if ($isHeadOffice): ?>
                    All customer information from the central database.
                <?php else: ?>
                    Customer information for your assigned branch only.
                <?php endif; ?>
            </span>

        </div>

        <div class="banner-icon">♙</div>

    </section>

    <section class="content-card">

        <div class="section-heading">

            <div>

                <h3>
                    All Customers (<?php echo count($customers); ?>)
                </h3>

                <span>Live Database Records</span>

            </div>

            <a href="customers.php?add=1" class="add-customer-btn">
                + Add Customer
            </a>

        </div>

        <?php if ($message): ?>

            <div class="success-message">
                <?php echo htmlspecialchars($message); ?>
            </div>

        <?php endif; ?>

        <?php if ($error): ?>

            <div class="error-message">
                <?php echo htmlspecialchars($error); ?>
            </div>

        <?php endif; ?>

        <!-- ADD CUSTOMER FORM -->

        <?php if (isset($_GET["add"])): ?>

            <div class="customer-form">

                <h3>Add New Customer</h3>

                <form method="POST" action="customers.php?add=1">

                    <input type="hidden" name="action" value="add">

                    <label>Customer Name</label>

                    <input
                        type="text"
                        name="full_name"
                        placeholder="Enter customer name"
                        required
                    >

                    <label>Email Address</label>

                    <input
                        type="email"
                        name="email"
                        placeholder="Enter email address"
                        required
                    >

                    <label>Phone Number</label>

                    <input
                        type="text"
                        name="phone"
                        placeholder="Enter phone number"
                        required
                    >

                    <label>Address</label>

                    <input
                        type="text"
                        name="address"
                        placeholder="Enter address"
                        required
                    >

                    <?php if ($isHeadOffice): ?>

                        <label>Select Branch</label>

                        <select name="branch_id" required>

                            <option value="">Select Branch</option>

                            <?php foreach ($branches as $branch): ?>

                                <option value="<?php echo (int)$branch["branch_id"]; ?>">
                                    <?php echo htmlspecialchars($branch["branch_name"]); ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    <?php else: ?>

                        <label>Your Branch</label>

                        <input
                            type="text"
                            value="<?php echo htmlspecialchars($branches[0]["branch_name"] ?? "Your Branch"); ?>"
                            readonly
                        >

                    <?php endif; ?>

                    <button type="submit">
                        Save Customer
                    </button>

                    <a href="customers.php"
                       style="margin-left:12px; color:#555;">
                        Cancel
                    </a>

                </form>

            </div>

        <?php endif; ?>

        <!-- CUSTOMER TABLE -->

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>
                        <th>ID</th>
                        <th>Customer Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Address</th>
                        <th>Branch</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if (count($customers) > 0): ?>

                        <?php foreach ($customers as $customer): ?>

                            <tr>

                                <td>
                                    <?php echo (int)$customer["customer_id"]; ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($customer["full_name"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($customer["email"] ?? ""); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($customer["phone"] ?? ""); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($customer["address"] ?? ""); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($customer["branch_name"] ?? "Not Assigned"); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($customer["status"]); ?>
                                </td>

                                <td>

                                    <div class="action-buttons">

                                        <a class="edit-btn"
                                           href="edit_customer.php?id=<?php echo (int)$customer["customer_id"]; ?>">
                                            Edit
                                        </a>

                                        <form method="POST"
                                              action="customers.php"
                                              onsubmit="return confirm('<?php
                                                  echo $customer["status"] === "Active"
                                                      ? "Deactivate this customer? Customer records and history will be preserved."
                                                      : "Activate this customer?";
                                              ?>');">

                                            <input type="hidden"
                                                   name="action"
                                                   value="status">

                                            <input type="hidden"
                                                   name="customer_id"
                                                   value="<?php echo (int)$customer["customer_id"]; ?>">

                                            <?php if ($customer["status"] === "Active"): ?>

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

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8">No customers found.</td>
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
