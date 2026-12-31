<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
if (active_role() === null) redirect('roles.php');

require __DIR__ . '/includes/home_role.php';
