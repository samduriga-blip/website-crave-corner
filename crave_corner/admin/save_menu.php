
<?php
require "../config/database.php";

if (empty($_SESSION['admin'])) {
    header("Location: login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: menu.php");
    exit;
}

$action = $_POST['action'] ?? '';

if ($action === 'add') {

    $name = trim($_POST['name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $category = $_POST['category'] ?? '';
    $price = (float)($_POST['price'] ?? 0);
    $image = trim($_POST['image'] ?? '');
    $stock = filter_var($_POST['stock'] ?? null, FILTER_VALIDATE_INT);

    $categories = ['Meals', 'Snacks', 'Drinks'];

    if (
        $name === '' ||
        $price <= 0 ||
        $stock === false ||
        $stock === null ||
        $stock < 0 ||
        !in_array($category, $categories, true) ||
        ($image !== '' && !filter_var($image, FILTER_VALIDATE_URL))
    ) {
        die("Invalid menu information.");
    }

    $availability = $stock > 0 ? 'Available' : 'Unavailable';

    $stmt = $conn->prepare(
        "INSERT INTO menu_items
        (name, description, category, price, image, stock, availability)
        VALUES (?, ?, ?, ?, ?, ?, ?)"
    );

    $stmt->bind_param(
        "sssdsis",
        $name,
        $description,
        $category,
        $price,
        $image,
        $stock,
        $availability
    );

    $stmt->execute();

} elseif ($action === 'update_stock') {

    $id = (int)($_POST['id'] ?? 0);
    $stock = filter_var($_POST['stock'] ?? null, FILTER_VALIDATE_INT);

    if ($id <= 0 || $stock === false || $stock === null || $stock < 0) {
        die("Invalid stock quantity.");
    }

    $stmt = $conn->prepare(
        "UPDATE menu_items
         SET stock = ?,
             availability = CASE
                 WHEN ? > 0 THEN 'Available'
                 ELSE 'Unavailable'
             END
         WHERE id = ?"
    );

    $stmt->bind_param("iii", $stock, $stock, $id);
    $stmt->execute();

} elseif ($action === 'delete') {

    $id = (int)($_POST['id'] ?? 0);

    if ($id <= 0) {
        die("Invalid menu item.");
    }

    $stmt = $conn->prepare(
        "DELETE FROM menu_items WHERE id = ?"
    );

    $stmt->bind_param("i", $id);
    $stmt->execute();

} else {
    die("Invalid action.");
}

header("Location: menu.php");
exit;
?>
