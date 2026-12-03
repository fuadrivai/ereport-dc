<?php
defined('BASEPATH') OR exit('No direct script access allowed');
class Api extends CI_Controller {
	function __construct() {
        parent::__construct();
        $this->sespre = $this->config->item('session_name_prefix');
        $this->d['admlevel'] = $this->session->userdata($this->sespre.'level');
        $this->d['admkonid'] = $this->session->userdata($this->sespre.'konid');
        $this->d['walikelas'] = $this->session->userdata($this->sespre.'walikelas');
        $this->d['url'] = "api";
        $get_tasm = $this->db->query("SELECT tahun FROM tahun WHERE aktif = 'Y'")->row_array();
        $this->d['tasm'] = $get_tasm['tahun'];
        $this->d['ta'] = substr($this->d['tasm'], 0, 4);

    }
    
    public function get_monthly_data() {
        $nis = $this->input->get('nis');

        if (empty($nis)) {
            $response = array('error' => 'Invalid nis parameter');
            $this->output
                 ->set_content_type('application/json')
                 ->set_output(json_encode($response));
            return;
        }

        // Get id_siswa from m_siswa based on nis
        $id_siswa = $this->db->query("SELECT id FROM m_siswa WHERE nis = '".$nis."'")->row_array();

        if (!$id_siswa) {
            $response = array('error' => 'No student found with nis '.$nis);
            $this->output
                 ->set_content_type('application/json')
                 ->set_output(json_encode($response));
            return;
        }

        $id_siswa = $id_siswa['id'];

        $this->load->model('Api_model');
        $data = $this->Api_model->get_monthly_data($id_siswa);

        $response = $data ? $data : array('error' => 'No data found for student with nis '.$nis);

        $this->output
             ->set_content_type('application/json')
             ->set_output(json_encode($response));
    }

    public function check_stakeholder_survey()
    {
        $this->output->set_header('Cache-Control: private, no-store, no-cache, must-revalidate');
        $this->output->set_header('Pragma: no-cache');
        $raw_nis = $this->input->get('nis');
        if (!is_scalar($raw_nis) || trim((string) $raw_nis) === '') {
            $this->output
                ->set_status_header(400)
                ->set_content_type('application/json')
                ->set_output(json_encode(array(
                    'success' => false,
                    'survey_due' => false,
                    'reason' => 'invalid_nis',
                    'surveys' => array()
                )));
            return;
        }

        // $student_id = (int) $this->session->userdata($this->sespre . 'konid');
        // if ($this->session->userdata($this->sespre . 'level') !== 'siswa' || $student_id < 1) {
        //     $this->output
        //         ->set_status_header(401)
        //         ->set_content_type('application/json')
        //         ->set_output(json_encode(array(
        //             'success' => false,
        //             'survey_due' => false,
        //             'reason' => 'authentication_required',
        //             'surveys' => array()
        //         )));
        //     return;
        // }
        $nis = trim((string) $raw_nis);
        $student = $this->db->select('id')->from('m_siswa')->where('nis', $nis)->get()->row_array();
        if (!$student) {
            $this->output->set_status_header(403)->set_content_type('application/json')->set_output(json_encode(array(
                    'success' => false,
                    'survey_due' => false,
                    'reason' => 'nis_session_mismatch',
                    'surveys' => array()
                )));
            return;
        }

        $student_id = $student['id'];

        $student = $this->db
            ->select('id')
            ->where('id', $student_id)
            ->where('nis', $nis)
            ->get('m_siswa')
            ->row_array();
        if (!$student) {
            $this->output
                ->set_status_header(403)
                ->set_content_type('application/json')
                ->set_output(json_encode(array(
                    'success' => false,
                    'survey_due' => false,
                    'reason' => 'nis_session_mismatch',
                    'surveys' => array()
                )));
            return;
        }

        if (
            !$this->db->field_exists('start_date', 'stakeholder_surveys')
            || !$this->db->field_exists('end_date', 'stakeholder_surveys')
        ) {
            $this->output
                ->set_status_header(503)
                ->set_content_type('application/json')
                ->set_output(json_encode(array(
                    'success' => false,
                    'survey_due' => false,
                    'reason' => 'survey_period_not_configured',
                    'surveys' => array()
                )));
            return;
        }

        $today = new DateTime('now', new DateTimeZone('Asia/Jakarta'));
        $today = $today->format('Y-m-d');
        $active_surveys = $this->db
            ->select('s.id, s.report_type, t.tahun')
            ->from('stakeholder_surveys s')
            ->join('tahun t', 't.id = s.tahun_id')
            ->where('s.is_active', 'Y')
            ->where('s.start_date <=', $today)
            ->where('s.end_date >=', $today)
            ->order_by('s.start_date', 'ASC')
            ->order_by('s.id', 'ASC')
            ->get()
            ->result_array();

        if (empty($active_surveys)) {
            $this->output
                ->set_content_type('application/json')
                ->set_output(json_encode(array(
                    'success' => true,
                    'survey_due' => false,
                    'reason' => 'no_active_survey',
                    'surveys' => array()
                )));
            return;
        }

        $survey_ids = array_map('intval', array_column($active_surveys, 'id'));
        $completed_rows = $this->db
            ->select('survey_id')
            ->where('student_id', $student_id)
            ->where('status', 'COMPLETED')
            ->where_in('survey_id', $survey_ids)
            ->get('stakeholder_survey_responses')
            ->result_array();
        $completed_survey_ids = array();
        foreach ($completed_rows as $row) {
            $completed_survey_ids[(int) $row['survey_id']] = true;
        }

        $pending_surveys = array();
        foreach ($active_surveys as $survey) {
            $survey_id = (int) $survey['id'];
            if (isset($completed_survey_ids[$survey_id])) {
                continue;
            }

            $semester = (int) substr((string) $survey['tahun'], -1);
            $pending_surveys[] = array(
                'id' => $survey_id,
                'type' => $survey['report_type'],
                'semester' => $semester,
                'url' => base_url('stakeholder_survey/form/' . $survey_id . '/' . $survey['report_type'] . '/' . $student_id)
            );
        }

        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode(array(
                'success' => true,
                'survey_due' => !empty($pending_surveys),
                'reason' => !empty($pending_surveys) ? 'pending_survey' : 'already_completed',
                'surveys' => $pending_surveys
            )));
    }
    
    
    public function get_siswa() {
        $q_siswa_per_kelas = $this->db->query("SELECT 
                                                        b.nis nis, b.nama nama
                                                        FROM t_kelas_siswa a
                                                        INNER JOIN m_siswa b ON a.id_siswa = b.id
                                                        AND a.ta = ".$this->d['ta']."
                                                        ORDER BY b.nama ASC")->result_array();
        echo json_encode($q_siswa_per_kelas);
    }
    
    public function post_attendance()
    {
            $json = file_get_contents('php://input');
            $requests = json_decode($json, true); // hasilnya array of records
        try {
            
            if (empty($requests) || !is_array($requests)) {
                log_message('error', 'Invalid JSON received: ' . $json);
                $response = [
                    'status'  => false,
                    'message' => "Array is invalid",
                    'data'=>$requests
                ];
            }
            
            foreach ($requests as $req) {
                if (!empty($req['user_id']) && !empty($req['palm_id']) && !empty($req['ts'])) {
                    $data = [
                        'nis'       => $req['user_id'],
                        'nama'      => $req['palm_id'],
                        'timestamp' => $req['ts']
                    ];
        
                    $insert = $this->db->insert('t_log_absensi', $data);
        
                    if (!$insert) {
                        // ambil error dari database CI3
                        $db_error = $this->db->error();
                        throw new Exception($db_error['message']);
                    }
        
                    $response = [
                        'status'    => true,
                        'message'   => 'Attendance inserted',
                        'insert_id' => $this->db->insert_id()
                    ];
                } else {
                    $response = [
                        'status'  => false,
                        'message' => "Invalid data array",
                        'data'=>$req
                    ];
                }
            }
        } catch (Exception $e) {
            $response = [
                'status'  => false,
                'message' => $e->getMessage(),
                'data'=>$requests
            ];
        }
    
        echo json_encode($response);
    }
    
    public function get_summary($nis, $month)
    {
        $this->load->database();

        if (!$nis || !$month) {
            echo json_encode([
                "error" => "Page not fund, 404!"
            ]);
            return;
        }
        
        $input = $nis;
        $output = explode('-', $input)[0];

        $start_date = $month . '-01';
        $end_date   = date('Y-m-t', strtotime($start_date));

        $query = $this->db->select('nis, nama, timestamp')
            ->where('nis', $output)
            ->where('timestamp >=', $start_date . ' 00:00:00')
            ->where('timestamp <=', $end_date . ' 23:59:59')
            ->order_by('timestamp', 'ASC')
            ->get('t_log_absensi');

        $rows = $query->result_array();

        if (empty($rows)) {
            echo json_encode([
                "total_late" => 0,
                "nis" => $output,
                "name" => null,
                "periode" => date('F Y', strtotime($start_date)),
                "data" => []
            ], JSON_PRETTY_PRINT);
            return;
        }

        date_default_timezone_set('Asia/Jakarta');

        $by_date = [];

        foreach ($rows as $r) {
            $local_ts = date('Y-m-d H:i:s', strtotime($r['timestamp'] . ' +7 hours'));
            $date = date('Y-m-d', strtotime($local_ts));
            $time = date('H:i:s', strtotime($local_ts));

            if (!isset($by_date[$date])) {
                $by_date[$date] = [
                    'in' => [],
                    'out' => []
                ];
            }

            if ($time >= '05:00:00' && $time <= '07:59:59') {
                $by_date[$date]['in'][] = $time;
            } elseif ($time >= '09:00:00' && $time <= '18:59:59') {
                $by_date[$date]['out'][] = $time;
            }
        }

        $period = new DatePeriod(
            new DateTime($start_date),
            new DateInterval('P1D'),
            (new DateTime($end_date))->modify('+1 day')
        );

        $total_late = 0;
        $data = [];

        foreach ($period as $d) {
            $date_str = $d->format('Y-m-d');

            $clock_in = isset($by_date[$date_str]['in']) && count($by_date[$date_str]['in']) > 0
                ? min($by_date[$date_str]['in'])
                : null;

            $clock_out = isset($by_date[$date_str]['out']) && count($by_date[$date_str]['out']) > 0
                ? max($by_date[$date_str]['out'])
                : null;

            if ($clock_in && $clock_in > '07:10:00') {
                $total_late++;
            }

            $data[] = [
                'date' => $date_str,
                'clock_in' => $clock_in,
                'clock_out' => $clock_out
            ];
        }

        $name = $rows[0]['nama'];

        $result = [
            'total_late' => $total_late,
            'nis' => $nis,
            'name' => $name,
            'periode' => date('F Y', strtotime($start_date)),
            'data' => $data
        ];

        $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode($result, JSON_PRETTY_PRINT));
    }

}