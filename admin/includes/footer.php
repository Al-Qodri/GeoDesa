            </div>
            <footer>
                <div class="footer clearfix mb-0 text-muted">
                    <div class="float-start">
                        <p>Dibuat dengan <span class="text-danger"><i class="bi bi-heart-fill icon-mid"></i></span> untuk Kemajuan Desa</p>
                    </div>
                    <div class="float-end">
                        <p>GeoDesa</p>
                    </div>
                </div>
            </footer>
        </div>
    </div>
    <?php
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    $pos = strpos($script, '/admin/');
    $pathAfterAdmin = $pos !== false ? substr($script, $pos + strlen('/admin/')) : '';
    $dirAfter = dirname($pathAfterAdmin);
    $depth = ($dirAfter !== '.' && $dirAfter !== '/') ? (substr_count($dirAfter, '/') + 1) : 0;
    $assetPrefix = str_repeat('../', $depth);
    ?>
    <script src="<?php echo $assetPrefix; ?>template-mazer/dist/assets/static/js/components/dark.js"></script>
    <script src="<?php echo $assetPrefix; ?>template-mazer/dist/assets/extensions/perfect-scrollbar/perfect-scrollbar.min.js"></script>
    <script src="<?php echo $assetPrefix; ?>template-mazer/dist/assets/compiled/js/app.js"></script>
</body>
</html>
