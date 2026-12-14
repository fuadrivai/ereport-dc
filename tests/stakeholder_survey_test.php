<?php
define('BASEPATH', __DIR__);
class CI_Model { public $db; }
class CI_Controller {}
require __DIR__ . '/../application/modules/stakeholder_survey/models/Stakeholder_survey_model.php';
require __DIR__ . '/../application/modules/stakeholder_survey/controllers/Stakeholder_survey.php';

function check($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

class SurveyResult
{
    private $rows;
    public function __construct($rows) { $this->rows = array_values($rows); }
    public function row_array() { return isset($this->rows[0]) ? $this->rows[0] : null; }
    public function result_array() { return $this->rows; }
}

class SurveyDatabase
{
    public $tables = array();
    private $filters = array();
    public function select($value) { return $this; }
    public function where($key, $value) { $this->filters[$key] = $value; return $this; }
    public function get($table)
    {
        $filters = $this->filters;
        $this->filters = array();
        $rows = isset($this->tables[$table]) ? $this->tables[$table] : array();
        return new SurveyResult(array_filter($rows, function ($row) use ($filters) {
            foreach ($filters as $key => $value) {
                if (!isset($row[$key]) || (string) $row[$key] !== (string) $value) return false;
            }
            return true;
        }));
    }
    public function insert($table, $row)
    {
        if ($table === 'stakeholder_survey_responses') $row['id'] = 7;
        $this->tables[$table][] = $row;
        return true;
    }
    public function insert_id() { return 7; }
    public function trans_start() {}
    public function trans_complete() {}
    public function trans_rollback() {}
    public function trans_status() { return true; }
}

class TestSurveyModel extends Stakeholder_survey_model
{
    public $questions;
    public function is_open($survey) { return true; }
    public function get_student_class_id($student_id, $tahun_code) { return null; }
    public function get_applicable_questions($survey_id, $class_id) { return $this->questions; }
}

$question = array(
    'id' => 5, 'question' => 'Choose', 'question_indonesian' => '',
    'question_type' => 'RADIO', 'is_required' => 'Y', 'is_ranked' => 'N',
    'comment_prompt' => 'Why?', 'comment_prompt_indonesian' => '',
    'max_length' => 100, 'min_choices' => null, 'max_choices' => null,
    'options' => array(array('id' => 11, 'option_label' => 'Yes', 'option_label_indonesian' => '')),
    'items' => array()
);
$db = new SurveyDatabase();
$db->tables = array(
    'stakeholder_surveys' => array(array('id' => 1, 'is_active' => 'Y', 'is_mandatory' => 'Y',
        'tahun_id' => 2, 'report_type' => 'MIDTERM', 'title' => 'Survey', 'description' => '')),
    'tahun' => array(array('id' => 2, 'tahun' => '20261')),
    'm_siswa' => array(array('id' => 3, 'nama' => 'Student')),
    'stakeholder_survey_question_options' => array(array('id' => 11, 'question_id' => 5))
);
$model = new TestSurveyModel();
$model->db = $db;
$model->questions = array($question);
$answers = array(5 => '11');
$comments = array(5 => 'Because');
check(!$model->save_submission(1, 4, 3, $answers, array(), true, array())['ok'], 'Missing reason must fail validation');
check($model->save_submission(1, 4, 3, $answers, array(), true, $comments)['ok'], 'Valid reason must pass review');
$optional = $question;
$optional['is_required'] = 'N';
$model->questions = array($optional);
check(!$model->save_submission(1, 4, 3, array(), array(), true, $comments)['ok'], 'Reason without a selection must not be discarded');
$essay = $question;
$essay['id'] = 6;
$essay['question_type'] = 'ESSAY';
$essay['options'] = array();
$model->questions = array($question, $essay);
check(!$model->save_submission(1, 4, 3, $answers, array(), true, $comments)['ok'], 'Another required answer must still fail validation');
$model->questions = array($question);

$controller = (new ReflectionClass('Stakeholder_survey'))->newInstanceWithoutConstructor();
$reviewMethod = new ReflectionMethod('Stakeholder_survey', 'build_answer_review');
$reviewMethod->setAccessible(true);
$review = $reviewMethod->invoke($controller, array($question), $answers, array(), $comments);
check($review[0]['answers'][1]['value'] === 'Because', 'Review must show reason');
$answer_review = $review;
$survey = $db->tables['stakeholder_surveys'][0];
$student = array('nama' => 'Student');
$student_class = '';
$matrix_answers = array();
$comment_answers = $comments;
function base_url($path = '') { return $path; }
ob_start();
include __DIR__ . '/../application/modules/stakeholder_survey/views/parent/confirm.php';
$html = ob_get_clean();
check(strpos($html, 'name="comment_answers[5]" value="Because"') !== false, 'Review must post reason on edit and confirmation');
$questions = array($question);
$tahun = array('tahun' => '20261');
$report_type = 'MIDTERM';
$old_answers = $answers;
$old_matrix_answers = array();
$old_comment_answers = $comments;
$old_rank_answers = array();
$server_answers = true;
$draft_key = 'test';
$survey_error = 'Validation failed';
ob_start();
include __DIR__ . '/../application/modules/stakeholder_survey/views/parent/form.php';
$formHtml = ob_get_clean();
check(strpos($formHtml, 'name="comment_answers[5]"') !== false && strpos($formHtml, '>Because</textarea>') !== false,
    'Server form must preserve reason after validation or edit');

check($model->save_submission(1, 4, 3, $answers, array(), false, $comments)['ok'], 'Confirmation must save');
$stored = $db->tables['stakeholder_survey_answers'][0]['answer'];
check($model->decode_answer($stored) === array('answer' => '11', 'comment' => 'Because'), 'Structured answer must retain reason');
check($model->decode_answer('11') === array('answer' => '11', 'comment' => ''), 'Legacy radio answer must remain readable');
$snapshot = json_decode($db->tables['stakeholder_survey_responses'][0]['response_snapshot'], true);
check($snapshot['questions'][0]['display_answers'][1]['value'] === 'Because', 'Snapshot must retain reason');

$ranked = $question;
$ranked['question_type'] = 'CHECKBOX';
$ranked['is_ranked'] = 'Y';
$order = new ReflectionMethod('Stakeholder_survey', 'order_ranked_answers');
$order->setAccessible(true);
$rankAnswers = array(5 => array('11', '12'));
$arguments = array(array($ranked), &$rankAnswers, array(5 => array(11 => '2', 12 => '1')));
check($order->invokeArgs($controller, $arguments) === '' && $rankAnswers[5] === array('12', '11'), 'Ranks must determine answer order');
$rankAnswers = array(5 => array('11', '12'));
$arguments = array(array($ranked), &$rankAnswers, array(5 => array(11 => '1', 12 => '1')));
check($order->invokeArgs($controller, $arguments) !== '', 'Duplicate ranks must fail');
echo "Stakeholder survey tests passed.\n";
