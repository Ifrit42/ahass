<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/stock_list.php';
require_role('mechanic');
render_stock_list(false);
