<?php
require __DIR__ . '/../includes/connection.php';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/footer.php';
requirePermission("manage_users");

function userNotice($message, $type = "success") { $_SESSION["user_message"] = $message; $_SESSION["user_message_type"] = $type; }

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    checkToken();
    $users = loadUsers();

    if (isset($_POST["add_user"])) {
        $name = strtolower(trim($_POST["username"] ?? ""));
        $password = $_POST["password"] ?? "";
        $role = $_POST["role"] ?? "attendant";
        if (!preg_match('/^[a-z0-9_.-]{3,20}$/', $name)) {
            userNotice("Username must be 3–20 letters, numbers, dots, dashes or underscores.", "error");
        } elseif (isset($users[$name])) {
            userNotice("That username is already taken.", "error");
        } elseif (strlen($password) < 8) {
            userNotice("Password must be at least 8 characters.", "error");
        } elseif (!isset(ROLE_PERMISSIONS[$role])) {
            userNotice("Choose a valid role.", "error");
        } else {
            addUser($name, $password, $role);
            try { recordActivity("Account added (" . $role . ")", $name, $_SESSION["username"]); } catch (RuntimeException $e) { error_log($e->getMessage()); }
            userNotice("Account “" . $name . "” created as " . $role . ".");
        }
    } elseif (isset($_POST["remove_user"])) {
        $name = strtolower($_POST["username"] ?? "");
        $admins = count(array_filter($users, static function ($u) { return $u["role"] === "admin"; }));
        if (!isset($users[$name])) {
            userNotice("Account not found.", "error");
        } elseif ($name === $_SESSION["username"]) {
            userNotice("You cannot remove your own account.", "error");
        } elseif ($users[$name]["role"] === "admin" && $admins <= 1) {
            userNotice("The last administrator cannot be removed.", "error");
        } else {
            removeUser($name);
            try { recordActivity("Account removed", $name, $_SESSION["username"]); } catch (RuntimeException $e) { error_log($e->getMessage()); }
            userNotice("Account “" . $name . "” removed.");
        }
    }
    header("Location: users.php");
    exit;
}

$users = loadUsers();
$currentPage = "users";
$pageTitle = "Users";
include "header.php";
?>

<section class="page-heading">
    <div>
        <span class="eyebrow">ADMINISTRATION</span>
        <h1>Users and roles</h1>
        <p>Add or remove staff accounts. Removed accounts are signed out on their next click.</p>
    </div>
</section>

<?php if (isset($_SESSION["user_message"])): ?>
    <p class="notice <?php echo htmlspecialchars($_SESSION["user_message_type"]); ?>" role="status"><?php echo htmlspecialchars($_SESSION["user_message"]); ?></p>
    <?php unset($_SESSION["user_message"], $_SESSION["user_message_type"]); ?>
<?php endif; ?>

<section class="panel">
    <div class="panel-heading"><h2>Add an account</h2></div>
    <form method="POST" class="user-form">
        <input type="hidden" name="token" value="<?php echo htmlspecialchars($_SESSION["token"]); ?>">
        <div><label for="nu">Username</label><input id="nu" name="username" required minlength="3" maxlength="20" autocomplete="off"></div>
        <div><label for="np">Temporary password</label><input id="np" name="password" type="password" required minlength="8" autocomplete="new-password"></div>
        <div><label for="nr">Role</label><select id="nr" name="role"><option value="attendant">Attendant</option><option value="admin">Admin</option></select></div>
        <button type="submit" name="add_user" class="primary-button">Add account</button>
    </form>
</section>

<section class="panel">
    <div class="panel-heading"><h2>Accounts</h2><span class="summary-chip"><?php echo count($users); ?> total</span></div>
    <div class="table-wrap"><table>
        <thead><tr><th>Username</th><th>Role</th><th>Created</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($users as $name => $u): ?>
            <tr>
                <td><strong><?php echo htmlspecialchars($name); ?></strong><?php echo $name === $_SESSION["username"] ? " <span class='muted'>(you)</span>" : ""; ?></td>
                <td><span class="event-tag <?php echo $u["role"] === "admin" ? "manual" : ""; ?>"><?php echo ucfirst($u["role"]); ?></span></td>
                <td><?php echo htmlspecialchars($u["created"] ?? ""); ?></td>
                <td style="text-align:right">
                    <?php if ($name !== $_SESSION["username"]): ?>
                    <form method="POST" style="margin:0"><input type="hidden" name="token" value="<?php echo htmlspecialchars($_SESSION["token"]); ?>"><input type="hidden" name="username" value="<?php echo htmlspecialchars($name); ?>">
                        <button type="submit" name="remove_user" class="danger-btn" onclick="return confirm('Remove account <?php echo htmlspecialchars($name, ENT_QUOTES); ?>?')">Remove</button></form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>

<section class="panel">
    <div class="panel-heading"><h2>What each role can do</h2></div>
    <div class="table-wrap"><table>
        <thead><tr><th>Permission</th><th>Admin</th><th>Attendant</th></tr></thead>
        <tbody>
            <tr><td>Open and close the gate</td><td>✓</td><td>✓</td></tr>
            <tr><td>Update parking space status</td><td>✓</td><td>✓</td></tr>
            <tr><td>View activity logs</td><td>✓</td><td>✓ (read-only)</td></tr>
            <tr><td>Add or remove parking spaces</td><td>✓</td><td>—</td></tr>
            <tr><td>Add or remove accounts</td><td>✓</td><td>—</td></tr>
        </tbody>
    </table></div>
</section>

<?php include "footer.php"; ?>
