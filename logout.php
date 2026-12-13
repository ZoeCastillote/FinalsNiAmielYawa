<?php
require 'includes/init.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') { $_SESSION = []; session_destroy(); }
redirect('login.php');
