<?php
// ============================================================
// File: includes/partials/resident_picker.php
// "Find a resident first" box. The page that includes it defines:
//   $picker_title    heading text
//   $picker_url      page that receives ?resident_id=...
//   $picker_extra    extra values to keep in the link (array, may be empty)
//   $picker_q        what the user searched for
//   $picker_results  matching residents (array)
// ============================================================

/**
 * Variables that the page including this file provides.
 * (These lines only tell the code editor that the variables exist. They do nothing when the page runs.)
 * @var string $picker_title heading text
 * @var string $picker_url page that receives ?resident_id=
 * @var array $picker_extra extra values kept in the link
 * @var string $picker_q what the user searched for
 * @var array $picker_results matching residents
 */
?>
<div class="card">
    <div class="card-header"><?php echo e($picker_title); ?></div>
    <div class="card-body">
        <form method="get" action="<?php echo e($picker_url); ?>" class="row g-2 mb-3">
            <?php foreach ($picker_extra as $key => $value) : ?>
                <input type="hidden" name="<?php echo e($key); ?>" value="<?php echo e($value); ?>">
            <?php endforeach; ?>
            <div class="col-12 col-md-8">
                <input type="text" class="form-control" name="q" maxlength="100" minlength="2" required
                       placeholder="Type at least 2 letters of the name or the resident number" value="<?php echo e($picker_q); ?>">
            </div>
            <div class="col-12 col-md-4">
                <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i>Search</button>
            </div>
        </form>

        <?php if ($picker_q !== '') : ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead><tr><th>Resident no.</th><th>Name</th><th>Age</th><th>Sex</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($picker_results as $r) : ?>
                            <tr>
                                <td><?php echo e($r['resident_no']); ?></td>
                                <td><?php echo e(Resident::full_name($r)); ?></td>
                                <td><?php echo e(calculate_age($r['birth_date'])); ?></td>
                                <td><?php echo e($r['sex']); ?></td>
                                <td class="text-end">
                                    <a class="btn btn-sm btn-success"
                                       href="<?php echo e($picker_url . '?' . http_build_query(array_merge($picker_extra, ['resident_id' => $r['id']]))); ?>">
                                        <i class="bi bi-check-lg me-1"></i>Select
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$picker_results) : ?>
                            <tr><td colspan="5" class="text-center text-muted py-3">No active resident found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
