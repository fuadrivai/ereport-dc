<?php
defined('BASEPATH') OR exit('No direct script access allowed');

class Stakeholder_survey_model extends CI_Model
{
    public function get_survey($tahun_id, $report_type)
    {
        return $this->db
            ->where('tahun_id', (int) $tahun_id)
            ->where('report_type', $report_type)
            ->where('is_active', 'Y')
            ->where('is_mandatory', 'Y')
            ->get('stakeholder_surveys')
            ->row_array();
    }

    public function get_student_class_id($student_id, $tahun_code)
    {
        $year = substr((string) $tahun_code, 0, 4);
        $row = $this->db
            ->select('id_kelas')
            ->where('id_siswa', (int) $student_id)
            ->where('ta', (int) $year)
            ->order_by('id', 'DESC')
            ->get('t_kelas_siswa_reguler')
            ->row_array();

        if (!$row) {
            $row = $this->db
                ->select('id_kelas')
                ->where('id_siswa', (int) $student_id)
                ->where('ta', (int) $year)
                ->order_by('id', 'DESC')
                ->get('t_kelas_siswa')
                ->row_array();
        }

        return $row ? (int) $row['id_kelas'] : null;
    }

    public function get_applicable_questions($survey_id, $class_id)
    {
        $this->db
            ->select('q.*')
            ->from('stakeholder_survey_questions q')
            ->where('q.survey_id', (int) $survey_id)
            ->where('q.is_active', 'Y')
            ->group_start()
                ->where('NOT EXISTS (SELECT 1 FROM stakeholder_survey_question_classes qc WHERE qc.question_id = q.id)', null, false)
                ->or_group_start()
                    ->where('EXISTS (SELECT 1 FROM stakeholder_survey_question_classes qc WHERE qc.question_id = q.id AND qc.class_id = ' . (int) $class_id . ')', null, false)
                ->group_end()
            ->group_end()
            ->order_by('q.sort_order', 'ASC')
            ->order_by('q.id', 'ASC');

        $questions = $this->db->get()->result_array();

        foreach ($questions as &$question) {
            if (in_array($question['question_type'], array('RADIO', 'CHECKBOX', 'RATING', 'RATING_MATRIX'), true)) {
                $question['options'] = $this->db
                    ->where('question_id', (int) $question['id'])
                    ->order_by('sort_order', 'ASC')
                    ->order_by('id', 'ASC')
                    ->get('stakeholder_survey_question_options')
                    ->result_array();
            } else {
                $question['options'] = array();
            }
            $question['items'] = $question['question_type'] === 'RATING_MATRIX'
                ? $this->db
                    ->where('question_id', (int) $question['id'])
                    ->order_by('sort_order', 'ASC')
                    ->order_by('id', 'ASC')
                    ->get('stakeholder_survey_question_items')
                    ->result_array()
                : array();
        }

        return $questions;
    }

    public function is_completed($survey_id, $student_id)
    {
        return $this->db
            ->where('survey_id', (int) $survey_id)
            ->where('student_id', (int) $student_id)
            ->where('status', 'COMPLETED')
            ->count_all_results('stakeholder_survey_responses') > 0;
    }

    public function get_old_answers($survey_id, $student_id)
    {
        $response = $this->db
            ->where('survey_id', (int) $survey_id)
            ->where('student_id', (int) $student_id)
            ->get('stakeholder_survey_responses')
            ->row_array();
        if (!$response) {
            return array();
        }

        $answers = $this->db
            ->where('response_id', (int) $response['id'])
            ->get('stakeholder_survey_answers')
            ->result_array();
        $old_answers = array();
        foreach ($answers as $answer) {
            $old_answers[(int) $answer['question_id']] = $answer['answer'];
        }
        return $old_answers;
    }

    public function parse_checkbox_answer($answer)
    {
        $answer_text = is_scalar($answer) ? (string) $answer : '';
        $decoded = json_decode($answer_text, true);

        if (
            is_array($decoded)
            && isset($decoded['format'], $decoded['selected_ids'])
            && $decoded['format'] === 'ranked_v1'
            && is_array($decoded['selected_ids'])
        ) {
            $selected_ids = array();
            foreach ($decoded['selected_ids'] as $option_id) {
                if (is_scalar($option_id) && ctype_digit((string) $option_id) && (int) $option_id > 0) {
                    $selected_ids[] = (int) $option_id;
                }
            }
            return array('selected_ids' => $selected_ids, 'ranked' => true);
        }

        $selected_ids = trim($answer_text) === '' ? array() : explode(',', $answer_text);
        $selected_ids = array_values(array_filter(array_map('intval', $selected_ids), function ($option_id) {
            return $option_id > 0;
        }));
        return array('selected_ids' => $selected_ids, 'ranked' => false);
    }

    public function has_unanswered_questions($survey_id, $student_id, $class_id)
    {
        $questions = $this->get_applicable_questions($survey_id, $class_id);
        $old_answers = $this->get_old_answers($survey_id, $student_id);
        $old_matrix_answers = $this->get_old_matrix_answers($survey_id, $student_id);

        foreach ($questions as $question) {
            $question_id = (int) $question['id'];
            if ($question['question_type'] === 'RATING_MATRIX') {
                if (
                    $question['is_required'] === 'Y'
                    && count(isset($old_matrix_answers[$question_id]) ? $old_matrix_answers[$question_id] : array()) < count($question['items'])
                ) {
                    return true;
                }
                continue;
            }

            $has_answer = array_key_exists($question_id, $old_answers) && trim((string) $old_answers[$question_id]) !== '';
            if ($has_answer) {
                continue;
            }

            $minimum = $question['min_choices'] === null ? 0 : (int) $question['min_choices'];
            if ($question['is_required'] === 'Y') {
                $minimum = max(1, $minimum);
            }
            if ($minimum > 0 || $question['is_required'] === 'Y') {
                return true;
            }
        }
        return false;
    }

    public function get_old_matrix_answers($survey_id, $student_id)
    {
        $response = $this->db
            ->where('survey_id', (int) $survey_id)
            ->where('student_id', (int) $student_id)
            ->get('stakeholder_survey_responses')
            ->row_array();
        if (!$response) {
            return array();
        }

        $rows = $this->db
            ->select('qi.question_id, ma.question_item_id, ma.rating_value')
            ->from('stakeholder_survey_matrix_answers ma')
            ->join('stakeholder_survey_question_items qi', 'qi.id = ma.question_item_id')
            ->where('ma.response_id', (int) $response['id'])
            ->get()
            ->result_array();
        $answers = array();
        foreach ($rows as $row) {
            $answers[(int) $row['question_id']][(int) $row['question_item_id']] = (int) $row['rating_value'];
        }
        return $answers;
    }

    private function build_response_snapshot($survey, $questions, $answers, $matrix_answers)
    {
        $snapshot = array(
            'survey_title' => (string) $survey['title'],
            'questions' => array()
        );

        foreach ($questions as $question) {
            $question_id = (int) $question['id'];
            $raw_answer = isset($answers[$question_id]) ? (string) $answers[$question_id] : '';
            $display_answers = array();

            if ($question['question_type'] === 'RATING_MATRIX') {
                $question_matrix_answers = isset($matrix_answers[$question_id])
                    ? $matrix_answers[$question_id]
                    : array();
                foreach ($question['items'] as $item) {
                    $item_id = (int) $item['id'];
                    $rating = isset($question_matrix_answers[$item_id])
                        ? (int) $question_matrix_answers[$item_id]
                        : 0;
                    $value = 'Not answered';
                    if ($rating > 0) {
                        $value = 'Rating ' . $rating;
                        if (isset($question['options'][$rating - 1])) {
                            $option = $question['options'][$rating - 1];
                            $value .= ' - ' . $option['option_label'];
                            if (!empty($option['option_label_indonesian'])) {
                                $value .= ' / ' . $option['option_label_indonesian'];
                            }
                        }
                    }
                    $display_answers[] = array(
                        'label' => $item['item_label'],
                        'label_indonesian' => $item['item_label_indonesian'],
                        'value' => $value
                    );
                }
                if ($raw_answer !== '') {
                    $display_answers[] = array(
                        'label' => $question['comment_prompt'],
                        'label_indonesian' => $question['comment_prompt_indonesian'],
                        'value' => $raw_answer
                    );
                }
            } elseif ($question['question_type'] === 'RATING') {
                $rating = ctype_digit($raw_answer) ? (int) $raw_answer : 0;
                $value = 'Not answered';
                if ($rating > 0) {
                    $value = 'Rating ' . $rating;
                    if (isset($question['options'][$rating - 1])) {
                        $option = $question['options'][$rating - 1];
                        $value .= ' - ' . $option['option_label'];
                        if (!empty($option['option_label_indonesian'])) {
                            $value .= ' / ' . $option['option_label_indonesian'];
                        }
                    }
                }
                $display_answers[] = array(
                    'label' => 'Rating',
                    'label_indonesian' => '',
                    'value' => $value
                );
            } elseif ($question['question_type'] === 'CHECKBOX') {
                $parsed_answer = $this->parse_checkbox_answer($raw_answer);
                $selected_labels = array();
                foreach ($parsed_answer['selected_ids'] as $rank_index => $option_id) {
                    foreach ($question['options'] as $option) {
                        if ((int) $option['id'] === $option_id) {
                            $label = $option['option_label'];
                            if (!empty($option['option_label_indonesian'])) {
                                $label .= ' / ' . $option['option_label_indonesian'];
                            }
                            $selected_labels[] = $parsed_answer['ranked']
                                ? ($rank_index + 1) . '. ' . $label
                                : $label;
                            break;
                        }
                    }
                }
                $display_answers[] = array(
                    'label' => 'Answer',
                    'label_indonesian' => '',
                    'value' => !empty($selected_labels) ? implode(', ', $selected_labels) : 'Not answered'
                );
            } elseif ($question['question_type'] === 'RADIO') {
                $selected_id = (int) $raw_answer;
                $selected_label = '';
                foreach ($question['options'] as $option) {
                    if ((int) $option['id'] === $selected_id) {
                        $selected_label = $option['option_label'];
                        if (!empty($option['option_label_indonesian'])) {
                            $selected_label .= ' / ' . $option['option_label_indonesian'];
                        }
                        break;
                    }
                }
                $display_answers[] = array(
                    'label' => 'Answer',
                    'label_indonesian' => '',
                    'value' => $selected_label !== '' ? $selected_label : 'Not answered'
                );
            } else {
                $display_answers[] = array(
                    'label' => 'Answer',
                    'label_indonesian' => '',
                    'value' => $raw_answer !== '' ? $raw_answer : 'Not answered'
                );
            }

            $snapshot['questions'][] = array(
                'question' => $question['question'],
                'question_indonesian' => $question['question_indonesian'],
                'display_answers' => $display_answers
            );
        }

        return json_encode($snapshot, JSON_UNESCAPED_UNICODE);
    }

    public function save_submission($survey_id, $parent_id, $student_id, $answers, $matrix_answers = array(), $rank_answers = array())
    {
        $survey = $this->db
            ->where('id', (int) $survey_id)
            ->where('is_active', 'Y')
            ->get('stakeholder_surveys')
            ->row_array();

        if (!$survey) {
            return array('ok' => false, 'error' => 'Survey is unavailable.');
        }

        $tahun = $this->db
            ->where('id', (int) $survey['tahun_id'])
            ->get('tahun')
            ->row_array();

        if (!$tahun) {
            return array('ok' => false, 'error' => 'Academic year not found.');
        }

        $class_id = $this->get_student_class_id($student_id, $tahun['tahun']);
        $semester = (int) substr((string) $tahun['tahun'], -1);
        $questions = $this->get_applicable_questions($survey_id, $class_id);
        $errors = array();
        $clean_answers = array();
        $clean_matrix_answers = array();

        foreach ($questions as $question) {
            $question_id = (int) $question['id'];
            $raw_value = isset($answers[$question_id]) ? $answers[$question_id] : '';

            if ($question['question_type'] === 'RATING_MATRIX') {
                if (!is_scalar($raw_value)) {
                    $errors[] = 'Invalid matrix comment.';
                    continue;
                }
                $comment = trim((string) $raw_value);
                if (!empty($question['max_length']) && strlen($comment) > (int) $question['max_length']) {
                    $errors[] = 'Matrix comment exceeds the character limit.';
                    continue;
                }

                $items = $question['items'];
                $rating_max = count($question['options']);
                $submitted_items = isset($matrix_answers[$question_id]) ? $matrix_answers[$question_id] : array();
                if (!is_array($submitted_items)) {
                    $errors[] = 'Invalid matrix ratings.';
                    continue;
                }

                $valid_item_ids = array();
                foreach ($items as $item) {
                    $valid_item_ids[(int) $item['id']] = true;
                }
                $clean_item_answers = array();
                $invalid_matrix_rating = false;
                foreach ($submitted_items as $item_id => $rating_value) {
                    if (!ctype_digit((string) $item_id) || !isset($valid_item_ids[(int) $item_id])) {
                        $errors[] = 'Invalid matrix subquestion.';
                        $invalid_matrix_rating = true;
                        break;
                    }
                    if ($rating_value === '') {
                        continue;
                    }
                    if (!is_scalar($rating_value) || !ctype_digit((string) $rating_value)) {
                        $errors[] = 'Matrix ratings must be whole numbers.';
                        $invalid_matrix_rating = true;
                        break;
                    }
                    $rating_value = (int) $rating_value;
                    if ($rating_value < 1 || $rating_value > $rating_max) {
                        $errors[] = 'Matrix ratings must be between 1 and ' . $rating_max . '.';
                        $invalid_matrix_rating = true;
                        break;
                    }
                    $clean_item_answers[(int) $item_id] = $rating_value;
                }
                if ($invalid_matrix_rating) {
                    continue;
                }
                if ($question['is_required'] === 'Y' && count($clean_item_answers) !== count($items)) {
                    $errors[] = 'Please answer every required matrix subquestion.';
                    continue;
                }
                if ($comment !== '') {
                    $clean_answers[$question_id] = $comment;
                }
                if (!empty($clean_item_answers)) {
                    $clean_matrix_answers[$question_id] = $clean_item_answers;
                }
                continue;
            }

            if ($question['question_type'] === 'CHECKBOX') {
                if (is_array($raw_value)) {
                    $raw_selected_ids = $raw_value;
                } elseif (is_scalar($raw_value) && trim((string) $raw_value) !== '') {
                    $raw_selected_ids = explode(',', trim((string) $raw_value));
                } else {
                    $raw_selected_ids = array();
                }

                $selected_ids = array();
                $invalid_selection = false;
                foreach ($raw_selected_ids as $raw_option_id) {
                    if (!is_scalar($raw_option_id) || !ctype_digit((string) $raw_option_id) || (int) $raw_option_id < 1) {
                        $invalid_selection = true;
                        break;
                    }
                    $selected_ids[] = (int) $raw_option_id;
                }
                $selected_ids = array_values(array_unique($selected_ids));

                if ($invalid_selection) {
                    $errors[] = 'Invalid checkbox selection.';
                    continue;
                }

                foreach ($selected_ids as $option_id) {
                    $option = $this->db
                        ->where('id', $option_id)
                        ->where('question_id', $question_id)
                        ->get('stakeholder_survey_question_options')
                        ->row_array();
                    if (!$option) {
                        $errors[] = 'Invalid checkbox option.';
                        $invalid_selection = true;
                        break;
                    }
                }
                if ($invalid_selection) {
                    continue;
                }

                $selected_count = count($selected_ids);
                $minimum = $question['min_choices'] === null ? 0 : (int) $question['min_choices'];
                if ($question['is_required'] === 'Y') {
                    $minimum = max(1, $minimum);
                }
                $maximum = $question['max_choices'] === null ? null : (int) $question['max_choices'];
                if ($selected_count < $minimum) {
                    $errors[] = 'Select at least ' . $minimum . ' option(s) for this checkbox question.';
                    continue;
                }
                if ($maximum !== null && $selected_count > $maximum) {
                    $errors[] = 'Select no more than ' . $maximum . ' option(s) for this checkbox question.';
                    continue;
                }

                $submitted_ranks = isset($rank_answers[$question_id]) ? $rank_answers[$question_id] : array();
                if (!is_array($submitted_ranks)) {
                    $errors[] = 'Invalid checkbox rankings.';
                    continue;
                }
                $rank_by_option = array();
                $invalid_ranking = false;
                foreach ($submitted_ranks as $raw_option_id => $raw_rank) {
                    if (
                        !ctype_digit((string) $raw_option_id)
                        || !in_array((int) $raw_option_id, $selected_ids, true)
                        || !is_scalar($raw_rank)
                        || !ctype_digit((string) $raw_rank)
                    ) {
                        $invalid_ranking = true;
                        break;
                    }
                    $rank = (int) $raw_rank;
                    if ($rank < 1 || $rank > $selected_count) {
                        $invalid_ranking = true;
                        break;
                    }
                    $rank_by_option[(int) $raw_option_id] = $rank;
                }
                if ($invalid_ranking || count($rank_by_option) !== $selected_count) {
                    $errors[] = 'Assign a rank to every selected checkbox option.';
                    continue;
                }
                if (count(array_unique(array_values($rank_by_option))) !== $selected_count) {
                    $errors[] = 'Checkbox option ranks must be unique.';
                    continue;
                }
                asort($rank_by_option, SORT_NUMERIC);
                $ranked_ids = array_map('intval', array_keys($rank_by_option));

                if (!empty($selected_ids)) {
                    $clean_answers[$question_id] = json_encode(array(
                        'format' => 'ranked_v1',
                        'selected_ids' => $ranked_ids
                    ));
                }
                continue;
            }

            if (is_array($raw_value)) {
                $value = implode(',', array_map('trim', $raw_value));
            } else {
                $value = trim((string) $raw_value);
            }

            if ($question['is_required'] === 'Y' && $value === '') {
                $errors[] = 'Required questions have not been answered.';
                continue;
            }

            if ($value === '') {
                continue;
            }

            if ($question['question_type'] === 'RATING') {
                $rating_max = count($question['options']);
                if (!ctype_digit($value) || (int) $value < 1 || (int) $value > $rating_max) {
                    $errors[] = 'Rating must be between 1 and ' . $rating_max . '.';
                    continue;
                }
                $value = (string) (int) $value;
            } elseif ($question['question_type'] === 'RADIO') {
                $option = $this->db
                    ->where('id', (int) $value)
                    ->where('question_id', $question_id)
                    ->get('stakeholder_survey_question_options')
                    ->row_array();
                if (!$option) {
                    $errors[] = 'Invalid radio option.';
                    continue;
                }
            } elseif ($question['question_type'] === 'ESSAY') {
                if (!empty($question['max_length']) && strlen($value) > (int) $question['max_length']) {
                    $errors[] = 'Essay answer exceeds the character limit.';
                    continue;
                }
            }

            $clean_answers[$question_id] = $value;
        }

        if (!empty($errors)) {
            return array('ok' => false, 'error' => implode(' ', array_unique($errors)));
        }

        $response_snapshot = $this->build_response_snapshot(
            $survey,
            $questions,
            $clean_answers,
            $clean_matrix_answers
        );
        if ($response_snapshot === false) {
            return array('ok' => false, 'error' => 'Survey answers could not be archived.');
        }

        $this->db->trans_start();

        $existing = $this->db
            ->where('survey_id', (int) $survey_id)
            ->where('student_id', (int) $student_id)
            ->get('stakeholder_survey_responses')
            ->row_array();

        if ($existing) {
            $response_id = (int) $existing['id'];
            $this->db
                ->where('id', $response_id)
                ->update('stakeholder_survey_responses', array(
                    'report_type' => $survey['report_type'],
                    'semester' => $semester,
                    'class_id' => $class_id,
                    'tahun_id' => (int) $tahun['id'],
                    'response_snapshot' => $response_snapshot,
                    'status' => 'COMPLETED',
                    'submitted_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ));
            $this->db->where('response_id', $response_id)->delete('stakeholder_survey_answers');
            $this->db->where('response_id', $response_id)->delete('stakeholder_survey_matrix_answers');
        } else {
            $now = date('Y-m-d H:i:s');
            $this->db->insert('stakeholder_survey_responses', array(
                'survey_id' => (int) $survey_id,
                'report_type' => $survey['report_type'],
                'semester' => $semester,
                'parent_id' => (int) $parent_id,
                'student_id' => (int) $student_id,
                'class_id' => $class_id,
                'tahun_id' => (int) $tahun['id'],
                'response_snapshot' => $response_snapshot,
                'status' => 'COMPLETED',
                'submitted_at' => $now,
                'created_at' => $now,
                'updated_at' => $now
            ));
            $response_id = (int) $this->db->insert_id();
        }

        foreach ($clean_answers as $question_id => $answer) {
            $this->db->insert('stakeholder_survey_answers', array(
                'response_id' => $response_id,
                'question_id' => (int) $question_id,
                'answer' => $answer,
                'created_at' => date('Y-m-d H:i:s')
            ));
        }

        foreach ($clean_matrix_answers as $question_ratings) {
            foreach ($question_ratings as $item_id => $rating_value) {
                $this->db->insert('stakeholder_survey_matrix_answers', array(
                    'response_id' => $response_id,
                    'question_item_id' => (int) $item_id,
                    'rating_value' => (int) $rating_value,
                    'created_at' => date('Y-m-d H:i:s')
                ));
            }
        }

        $this->db->trans_complete();

        if (!$this->db->trans_status()) {
            return array('ok' => false, 'error' => 'Survey could not be saved.');
        }

        return array('ok' => true);
    }
}
