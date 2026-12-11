
<?php
require_once __DIR__ . "/../includes/auth.php";
requireLogin();

require_once __DIR__ . "/../config/db.php";

$error = "";

$userRole = $_SESSION["user_role"];
$branchId = (int)$_SESSION["branch_id"];
$isHeadOffice = ($userRole === "HeadOffice");

// Get customer ID
$id = (int)($_GET["id"] ?? 0);

if ($id <= 0) {
    die("Invalid customer ID!");
}

// Fetch customer according to user role
if ($isHeadOffice) {

    $stmt = $conn->prepare(
        "SELECT * FROM customers WHERE customer_id = ?"
    );
    $stmt->execute([$id]);

} else {

    $stmt = $conn->prepare(
        "SELECT * FROM customers
         WHERE customer_id = ? AND branch_id = ?"
    );
    $stmt->execute([$id, $branchId]);
}

$customer = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$customer) {
    http_response_code(404);
    die("Customer not found or access denied!");
}

// Update customer
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $name = trim($_POST["full_name"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $phone = trim($_POST["phone"] ?? "");
    $address = trim($_POST["address"] ?? "");

    // Only Head Office can select another branch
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

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {

        $error = "Please enter a valid email address!";

    } else {

        try {

            if ($isHeadOffice) {

                $sql = "UPDATE customers
                        SET full_name = ?,
                            email = ?,
                            phone = ?,
                            address = ?,
                            branch_id = ?
                        WHERE customer_id = ?";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    $name,
                    $email,
                    $phone,
                    $address,
                    $newBranchId,
                    $id
                ]);

            } else {

                $sql = "UPDATE customers
                        SET full_name = ?,
                            email = ?,
                            phone = ?,
                            address = ?
                        WHERE customer_id = ?
                        AND branch_id = ?";

                $stmt = $conn->prepare($sql);

                $stmt->execute([
                    $name,
                    $email,
                    $phone,
                    $address,
                    $id,
                    $branchId
                ]);
            }

            header("Location: customers.php?updated=1");
            exit;

        } catch (PDOException $e) {

            $error = "Customer could not be updated. Check the email or database details.";
        }
    }

    // Keep entered values if validation fails
    $customer["full_name"] = $name;
    $customer["email"] = $email;
    $customer["phone"] = $phone;
    $customer["address"] = $address;
}

// Fetch branches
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
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>BankSync | Edit Customer</title>

    <link rel="stylesheet" href="../assets/style.css">

    <style>
        .edit-form {
            background: white;
            padding: 25px;
            border-radius: 10px;
            max-width: 650px;
        }

        .edit-form input,
        .edit-form select {
            width: 100%;
            padding: 12px;
            margin: 8px 0 18px;
            border: 1px solid #ddd;
            border-radius: 6px;
            box-sizing: border-box;
        }

        .edit-form button {
            background: #c69b45;
            color: white;
            border: none;
            padding: 12px 22px;
            border-radius: 6px;
            cursor: pointer;
        }

        .error-message {
            color: red;
            margin-bottom: 15px;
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
            <h2>Edit Customer</h2>
            <p>Update customer information</p>
        </div>
    </header>

    <section class="content-card">

        <h3>Update Customer Details</h3>

        <?php if ($error): ?>
            <p class="error-message">
                <?php echo htmlspecialchars($error); ?>
            </p>
        <?php endif; ?>

        <form method="POST" class="edit-form">

            <label>Customer Name</label>
            <input type="text" name="full_name"
                   value="<?php echo htmlspecialchars($customer["full_name"]); ?>"
                   required>

            <label>Email Address</label>
            <input type="email" name="email"
                   value="<?php echo htmlspecialchars($customer["email"]); ?>"
                   required>

            <label>Phone Number</label>
            <input type="text" name="phone"
                   value="<?php echo htmlspecialchars($customer["phone"]); ?>"
                   required>

            <label>Address</label>
            <input type="text" name="address"
                   value="<?php echo htmlspecialchars($customer["address"]); ?>"
                   required>

            <label>Branch</label>

            <?php if ($isHeadOffice): ?>

                <select name="branch_id" required>
                    <?php foreach ($branches as $branch): ?>
                        <option
                            value="<?php echo (int)$branch["branch_id"]; ?>"
                            <?php echo ($branch["branch_id"] == $customer["branch_id"]) ? "selected" : ""; ?>>
                            <?php echo htmlspecialchars($branch["branch_name"]); ?>
                        </option>
                    <?php endforeach; ?>
                </select>

            <?php else: ?>

                <input type="text"
                       value="<?php echo htmlspecialchars($branches[0]["branch_name"] ?? ""); ?>"
                       readonly>

            <?php endif; ?>

            <button type="submit">Update Customer</button>

            <a href="customers.php"
               style="margin-left:12px; color:#555;">
                Cancel
            </a>

        </form>

    </section>

</main>

</body>
</html>
