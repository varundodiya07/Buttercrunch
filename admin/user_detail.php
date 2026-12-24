<?php
header('Location: users.php?view='.(int)($_GET['id']??0));
exit;