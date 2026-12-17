<?php
require __DIR__ . '/inc/bootstrap.php';
if (is_post()) {
    require_post_csrf();
    $_SESSION = [];
    session_destroy();
}
redirect('login.php');
