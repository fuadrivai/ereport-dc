<div class="card">
  <div class="header">
    <h4 class="title">Completed Responses: <?= htmlspecialchars($survey['title'], ENT_QUOTES, 'UTF-8'); ?></h4>
  </div>
  <div class="content">
    <p>
      <strong>Period:</strong> <?= htmlspecialchars($survey['report_type'], ENT_QUOTES, 'UTF-8'); ?>
    </p>
    <p>
      <a class="btn btn-default" href="<?= base_url('stakeholder_survey'); ?>">Back to surveys</a>
      <a class="btn btn-success" href="<?= base_url('stakeholder_survey/results/' . (int) $survey['id']); ?>">View results</a>
    </p>
    <div class="table-responsive">
      <table class="table table-striped table-bordered" id="survey_responses_table" style="width: 100%;">
        <thead>
          <tr>
            <th>Student</th>
            <th>Grade / Class</th>
            <th>Semester</th>
            <th>Submitted At</th>
            <th>Action</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($responses as $response): ?>
            <?php
            $grade = !empty($response['tingkat']) ? 'Grade ' . $response['tingkat'] : '';
            $class_name = isset($response['class_name']) ? $response['class_name'] : '';
            $grade_class = trim($grade . ($grade !== '' && $class_name !== '' ? ' - ' : '') . $class_name);
            ?>
            <tr>
              <td><?= htmlspecialchars($response['student_name'], ENT_QUOTES, 'UTF-8'); ?></td>
              <td><?= htmlspecialchars($grade_class !== '' ? $grade_class : 'Not assigned', ENT_QUOTES, 'UTF-8'); ?></td>
              <td><?= !empty($response['semester']) ? (int) $response['semester'] : '&mdash;'; ?></td>
              <td><?= htmlspecialchars($response['submitted_at'] ? $response['submitted_at'] : '&mdash;', ENT_QUOTES, 'UTF-8'); ?></td>
              <td>
                <a class="btn btn-xs btn-info" href="<?= base_url('stakeholder_survey/response_detail/' . (int) $response['id']); ?>">Detail</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<script>
  $(document).ready(function () {
    $('#survey_responses_table').DataTable({
      pageLength: 10,
      lengthMenu: [10, 25, 50, 100],
      language: {
        emptyTable: 'No completed responses yet.'
      }
    });
  });
</script>
