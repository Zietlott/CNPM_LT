<?php
require_once __DIR__ . '/../../../backend/helpers/auth.php';
if (!isMember()) {
    header('Location: ../auth/login.php');
    exit;
}

$trainerId = filter_var($_GET['trainer_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
header('Location: ' . ($trainerId ? 'calendar.php?trainer_id=' . $trainerId : 'trainer.php'));
exit;
