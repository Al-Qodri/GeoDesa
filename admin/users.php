<?php
declare(strict_types=1);
/** Kompatibilitas: tautan lama /admin/users.php diarahkan ke halaman baru Admin > Anggota. */
header('Location: anggota/index.php', true, 302);
exit;
