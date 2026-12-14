<?php
define('BASEPATH', __DIR__);

class CI_Controller {
    public $db;
    public $config;
    public $session;
    public $load;
    public $input;
    public function __construct() {}
}

class TestResult {
    private $rows;
    public function __construct($rows) { $this->rows = $rows; }
    public function row_array() { return isset($this->rows[0]) ? $this->rows[0] : null; }
    public function result_array() { return $this->rows; }
    public function num_rows() { return count($this->rows); }
}

class TestDatabase {
    public $emptyKd = false;
    public $savedQuery;
    public function query($sql, $bindings = array()) {
        if (strpos($sql, 'SELECT tahun FROM tahun') !== false) {
            return new TestResult(array(array('tahun' => '20261')));
        }
        if (strpos($sql, 'FROM t_mapel_kd') !== false && strpos($sql, 'SELECT *') !== false) {
            if (strpos($sql, 'id_guru') !== false || $bindings !== array('16', '1', '1')) {
                throw new RuntimeException('KD harus dipilih menurut mapel, tingkat, dan semester.');
            }
            return new TestResult($this->emptyKd ? array() : array(
                array('id' => 1, 'no_kd' => '1.1'),
                array('id' => 5, 'no_kd' => '1.4')
            ));
        }
        if (strpos($sql, 'FROM t_guru_mapel a') !== false) {
            return new TestResult(array(array(
                'id' => 1598, 'id_guru' => 25, 'id_mapel' => '16', 'id_kelas' => 25,
                'tingkat' => '1', 'nmmapel' => 'Mapel', 'nmkelas' => 'Kelas',
                'nmguru' => 'Guru', 'lang' => 'ind', 'kkm' => 75
            )));
        }
        if (strpos($sql, 'FROM t_kelas_siswa_reguler a') !== false) {
            return new TestResult(array(array('id_siswa' => 7, 'nmsiswa' => 'Siswa')));
        }
        if (strpos($sql, 'FROM t_nilai a') !== false) {
            if (strpos($sql, 'a.id_mapel_kd') !== false && isset($GLOBALS['daily_values'])) {
                return new TestResult($GLOBALS['daily_values']);
            }
            return new TestResult(array());
        }
        if (strpos($sql, 'REPLACE INTO t_nilai') === 0) {
            $this->savedQuery = $sql;
            return true;
        }
        throw new RuntimeException('Query tidak diharapkan: '.$sql);
    }
}

class TestConfig {
    public function item($key) {
        return $key === 'session_name_prefix' ? '' : 1;
    }
}
class TestSession {
    public function userdata($key) { return 99; }
    public function set_flashdata($key, $value) {}
}
class TestInput {
    public function post($key) { return $key === 'id_kelas' ? 25 : 1598; }
}
class TestLoader {
    public function library($name) {}
}
class TestSheet {
    public $cells = array();
    public function setCellValue($cell, $value) { $this->cells[$cell] = $value; return $this; }
    public function getCell($cell) { return new TestCell(isset($this->cells[$cell]) ? $this->cells[$cell] : ''); }
    public function __call($name, $arguments) { return $this; }
}
class TestCell {
    private $value;
    public function __construct($value) { $this->value = $value; }
    public function getCalculatedValue() { return $this->value; }
}
if (isset($argv[1]) && $argv[1] === 'download_real') {
    define('APPPATH', __DIR__ . '/../application/');
    define('EXT', '.php');
    require APPPATH . 'libraries/Excel.php';
} else {
    class PHPExcel {
        public $sheet;
        public function __construct() { $this->sheet = new TestSheet(); }
        public function getProperties() { return $this->sheet; }
        public function setActiveSheetIndex($index) { return $this->sheet; }
        public function getActiveSheet() { return $this->sheet; }
        public function setActiveSheetIndexByName($name) { return $this->sheet; }
    }
    class PHPExcel_Style_Color { const COLOR_RED = 'red'; }
    class PHPExcel_Style_Alignment { const HORIZONTAL_CENTER = 'center'; }
    class PHPExcel_Style_Fill { const FILL_SOLID = 'solid'; }
    class PHPExcel_Style_Protection { const PROTECTION_UNPROTECTED = 'unprotected'; }
    class PHPExcel_IOFactory {
        public static function createWriter($excel, $type) { return new TestWriter($excel); }
        public static function createReaderForFile($file) { return new TestReader(); }
    }
}
class TestWriter {
    private $excel;
    public function __construct($excel) { $this->excel = $excel; }
    public function save($path) { echo json_encode($this->excel->sheet->cells); }
}
class TestReader {
    public function setReadDataOnly($value) {}
    public function load($file) {
        $excel = new PHPExcel();
        $excel->sheet->cells = array(
            'B4' => 16, 'B5' => 25, 'B6' => 25,
            'E7' => 'UTS', 'F7' => 'UAS',
            'C8' => 80, 'D8' => 90, 'E8' => 70, 'F8' => 75,
            'G8' => 'Mid', 'H8' => 'Final', 'I8' => 7, 'J8' => 'h-1', 'K8' => 'h-5'
        );
        if (isset($GLOBALS['old_excel'])) $excel->sheet->cells['K8'] = 'h-99';
        return $excel;
    }
}
function nilai_pre($kkm, $nilai, $lang) { return ''; }
function do_lang($kkm, $nilai) { return ''; }
function show_error($message, $status) { throw new RuntimeException($message, $status); }
function redirect($path) { throw new RuntimeException('redirect:'.$path); }

require __DIR__ . '/../application/modules/n_pengetahuan/controllers/N_pengetahuan.php';

class TestPengetahuan extends N_pengetahuan {
    public $d;
    public $sespre;
    public $kolom_xl;
    public function __construct() {
        $this->db = new TestDatabase();
        $this->config = new TestConfig();
        $this->session = new TestSession();
        $this->load = new TestLoader();
        $this->input = new TestInput();
        parent::__construct();
    }
}

$mode = isset($argv[1]) ? $argv[1] : '';
if ($mode === 'download_partial' || $mode === 'download_blank' || $mode === 'download_unscored' || $mode === 'download_real') {
    $GLOBALS['daily_values'] = array(
        array('nmsiswa' => 'Siswa', 'id_siswa' => 7, 'id_mapel_kd' => 1,
            'nilai' => $mode === 'download_unscored' ? '//Topik A' : '85//Topik A')
    );
    if ($mode !== 'download_partial' && $mode !== 'download_real') {
        $GLOBALS['daily_values'][] = array('nmsiswa' => 'Siswa', 'id_siswa' => 7, 'id_mapel_kd' => 5, 'nilai' => '//Topik B');
    }
}
if ($mode === 'download' || $mode === 'download_partial' || $mode === 'download_blank' || $mode === 'download_unscored' || $mode === 'download_real') {
    (new TestPengetahuan())->import('16-25');
}
if ($mode === 'upload' || $mode === 'upload_old') {
    $controller = new TestPengetahuan();
    if ($mode === 'upload_old') $GLOBALS['old_excel'] = true;
    $_FILES['import_excel'] = array('tmp_name' => '', 'name' => 'test.xlsx');
    try {
        $controller->import_nilai();
    } catch (RuntimeException $error) {
        if ($mode === 'upload_old') {
            if ($controller->db->savedQuery !== null) throw new RuntimeException('Nilai tidak boleh disimpan dari file lama.');
            echo $error->getCode().':'.$error->getMessage();
            exit;
        }
        if ($error->getMessage() !== 'redirect:n_pengetahuan/index/1598') throw $error;
    }
    echo $controller->db->savedQuery;
    exit;
}
if ($mode === 'empty') {
    $controller = new TestPengetahuan();
    $controller->db->emptyKd = true;
    try {
        $controller->import('16-25');
    } catch (RuntimeException $error) {
        echo $error->getCode().':'.$error->getMessage();
    }
    exit;
}

function run_case($mode) {
    $output = array();
    $status = 0;
    exec(escapeshellarg(PHP_BINARY).' -n '.escapeshellarg(__FILE__).' '.escapeshellarg($mode), $output, $status);
    if ($status !== 0) throw new RuntimeException($mode.' gagal: '.implode("\n", $output));
    return implode("\n", $output);
}
function check($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}
$cells = json_decode(run_case('download'), true);
check(is_array($cells), 'Unduhan tidak menghasilkan data spreadsheet.');
check($cells['C7'] === '1.1' && $cells['D7'] === '1.4', 'Kolom KD unduhan tidak sesuai.');
check($cells['E7'] === 'UTS' && $cells['I8'] === 7 && $cells['J8'] === 'h-1' && $cells['K8'] === 'h-5', 'Tata letak unduhan tidak sesuai untuk unggahan.');
$cells = json_decode(run_case('download_partial'), true);
check(is_array($cells) && $cells['C8'] === '85' && $cells['D8'] === '', 'Unduhan nilai parsial tidak valid.');
check(strpos($cells['G8'], 'Topik A') !== false && strpos($cells['G8'], 'Topik B') === false, 'Deskripsi harus menggunakan KD yang memiliki nilai.');
$cells = json_decode(run_case('download_blank'), true);
check(is_array($cells) && strpos($cells['G8'], 'Topik B') === false, 'KD dengan nilai kosong tidak boleh masuk deskripsi.');
$cells = json_decode(run_case('download_unscored'), true);
check(is_array($cells) && $cells['G8'] === '' && $cells['H8'] === '', 'KD tanpa nilai tidak boleh menghasilkan deskripsi.');
$sql = run_case('upload');
check(strpos($sql, "'h', '1598', '1', '7', '80'") !== false, 'Nilai KD pertama tidak diunggah dengan benar.');
check(strpos($sql, "'h', '1598', '5', '7', '90'") !== false, 'Nilai KD kedua tidak diunggah dengan benar.');
check(run_case('upload_old') === '400:Format KD pada file Excel tidak sesuai. Silakan unduh file Excel terbaru.', 'File dengan KD berbeda harus ditolak.');
check(run_case('empty') === '400:KD masih kosong. Silakan diisi', 'KD kosong harus menghasilkan kesalahan yang jelas.');
echo "Tes Excel pengetahuan berhasil.\n";
