<?php
// תקציב › לתשלום: קופה קטנה. חשבונית ששילם עובד/ת או מורה מכיסם, והתשלום (החזר) הוא אליהם ולא לספק.
return function (PDO $pdo): void {
  if (!$pdo->query("SHOW COLUMNS FROM budget_payables LIKE 'reimburse_to'")->fetch()) $pdo->exec("ALTER TABLE budget_payables ADD COLUMN reimburse_to VARCHAR(150) NOT NULL DEFAULT '', ADD KEY k_reimb (reimburse_to, status)");
};
