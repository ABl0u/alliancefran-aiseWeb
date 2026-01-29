<?php
require_once __DIR__ . '/../../config/init.php';

// Vérification de l'accès
if (!SessionManager::isLoggedIn() || SessionManager::getUserRole() !== 'Accueil') {
    header('Location: ../../auth/login.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../NShared/commonStyle.css">
    <title>Document</title>
</head>
<body>
    <?php include INCLUDES_PATH . '/navbar.php'; ?>
    <?php include INCLUDES_PATH . '/sidebar.php'; ?>
    <?php echo "hello"; ?>
</body>
</html>