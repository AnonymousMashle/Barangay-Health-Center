<?php
// ============================================================
// File: includes/footer.php
// Bottom of every page. Closes the tags opened in header.php,
// adds the "Are you sure?" dialog and loads the JavaScript.
// ============================================================

$show_layout = $show_layout ?? true;
?>
<?php if ($show_layout) : ?>
        </main>
    </div><!-- /.app-wrapper -->
<?php else : ?>
    </main>
<?php endif; ?>

    <footer class="app-footer text-center small text-muted py-3">
        <?php echo e(APP_NAME); ?> &middot; Demonstration system &middot; Use fictional data only
    </footer>

    <!-- One shared confirmation dialog.
         Add data-confirm="Your question?" to any button or link to use it. -->
    <div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="confirmModalTitle">Please confirm</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="confirmModalBody">Are you sure?</div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" id="confirmModalYes">Yes, continue</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="<?php echo e(url('assets/js/app.js')); ?>"></script>
    <?php
    // A page can load extra scripts by setting, before this footer is included:
    //     $extra_scripts = ['assets/js/residents.js'];
    foreach (($extra_scripts ?? []) as $script) : ?>
        <script src="<?php echo e(str_starts_with($script, 'https://') ? $script : url($script)); ?>"></script>
    <?php endforeach; ?>
</body>
</html>
