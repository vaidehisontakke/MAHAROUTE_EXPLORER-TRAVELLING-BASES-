<?php
require 'includes/auth.php';
$_SESSION = [];
session_destroy();
redirect('login.php');
