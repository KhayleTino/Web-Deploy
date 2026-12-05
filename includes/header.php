<?php
requireLogin();

$activeClass = static function ($page) use ($currentPage) {
    return $currentPage === $page ? "active" : "";
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#f6f8fc">
    <title><?php echo htmlspecialchars($pageTitle); ?> · ParkFlow</title>
    <meta name="csrf" content="<?php echo htmlspecialchars($_SESSION["token"]); ?>">
    <link rel="stylesheet" href="/style.css">
</head>
<body>
<header class="topbar">
    <a class="brand" href="dashboard.php" aria-label="ParkFlow home">
        <span class="brand-mark" aria-hidden="true">P</span>
        <span>ParkFlow</span>
    </a>

    <nav class="main-nav" aria-label="Main navigation">
        <a class="<?php echo $activeClass("dashboard"); ?>" href="dashboard.php">Overview</a>
        <a class="<?php echo $activeClass("slots"); ?>" href="slot_status.php">Lots</a>
        <a href="dashboard.php#gate-control">Gate Control</a>
        <a class="<?php echo $activeClass("logs"); ?>" href="entry_logs.php">Logs</a>
        <?php if (can("manage_users")): ?><a class="<?php echo $activeClass("users"); ?>" href="users.php">Users</a><?php endif; ?>
    </nav>

    <div class="topbar-account">
        <span class="account-avatar" aria-hidden="true">A</span>
        <span class="account-name"><?php echo htmlspecialchars(ucfirst($_SESSION["role"])); ?> · <?php echo htmlspecialchars($_SESSION["username"]); ?></span>
        <form method="POST" action="logout.php">
            <input type="hidden" name="token" value="<?php echo htmlspecialchars($_SESSION["token"]); ?>">
            <button type="submit" name="logout" class="logout-button">Log out</button>
        </form>
    </div>
</header>

<main class="page-content">
