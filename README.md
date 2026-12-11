# 🏦 BankSync – Distributed Banking Management System

**BankSync** is a web-based Distributed Banking Management System developed to manage banking operations across multiple branches. It provides a centralized platform for managing customers, bank accounts, transactions, inter-branch transfers, and financial reports.

The system is designed to demonstrate how banking operations can be managed efficiently across different branches.

## 🚀 Key Features

- **User Authentication:** Secure login and session-based access.
- **Customer Management:** Add, view, and manage customer records.
- **Account Management:** Manage customer bank accounts.
- **Branch Management:** Manage Head Office and multiple bank branches.
- **Transactions:** Handle deposits and withdrawals.
- **Inter-Branch Transfers:** Transfer funds between accounts across different branches.
- **Financial Reports:** View banking statistics and financial summaries.
- **Dashboard:** Access important banking information from one place.

## 🛠️ Technologies Used

| Technology | Purpose |
|---|---|
| PHP | Backend development |
| MySQL | Database management |
| HTML5 | Web page structure |
| CSS3 | Styling and layout |
| JavaScript | Frontend functionality |
| XAMPP | Local development server |
| MySQL Workbench | Database management |

## 🏢 System Structure

The system demonstrates banking operations across multiple branches:

- Head Office – Islamabad
- Branch 1 – Lahore
- Branch 2 – Karachi

Each branch can manage its banking operations, while the system supports inter-branch fund transfers and centralized reporting.

## ⚙️ Installation & Setup

Follow these steps to run BankSync locally.

### 1. Install Requirements

Install the following software:

- XAMPP
- PHP
- MySQL
- Web Browser

### 2. Clone the Repository

Open your terminal and run:

```bash
git clone https://github.com/Muneebchohan30/BankSync.git
```

### 3. Move Project to XAMPP

Copy the project folder into your XAMPP `htdocs` directory.

Example:

```text
C:\xampp\htdocs\BankSync
```

### 4. Configure the Database

1. Start Apache and MySQL from XAMPP Control Panel.
2. Create a MySQL database for BankSync.
3. Open the `config` folder.
4. Copy `db.example.php` and rename the copy to `db.php`.
5. Update the database name, username, password, and connection settings in `db.php`.

**Note:** Never upload your actual database credentials to GitHub.

### 5. Run the Project

Open your browser and visit:

```text
http://localhost/BankSync
```

## 📁 Project Structure

```text
BankSync/
│
├── assets/
│   ├── script.js
│   └── style.css
│
├── config/
│   └── db.example.php
│
├── includes/
│   └── auth.php
│
├── modules/
│   ├── accounts.php
│   ├── branches.php
│   ├── customers.php
│   ├── edit_account.php
│   ├── edit_customer.php
│   ├── reports.php
│   ├── transactions.php
│   └── transfers.php
│
├── dashboard.php
├── index.php
├── login.php
└── logout.php
```

## 🎯 Project Objectives

- Understand distributed banking operations.
- Manage banking data through a web-based system.
- Implement customer and account management.
- Support transactions and inter-branch fund transfers.
- Generate useful financial reports.
- Apply practical PHP and MySQL development concepts.

## 👨‍💻 Developer

**Muneeb Ur Rahman**

BS Computer Science  
University of Kotli AJ&K

**GitHub:** [Muneebchohan30](https://github.com/Muneebchohan30)

## 📌 Project Status

Developed as an academic semester project to demonstrate practical web development and distributed banking management concepts.

---

⭐ If you find this project useful, feel free to explore the repository.
