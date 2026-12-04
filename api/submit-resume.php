
<?php

header("Content-Type: application/json; charset=UTF-8");

session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/email_config.php';

use Smalot\PdfParser\Parser;

error_reporting(E_ALL);
ini_set('display_errors', 0);

// ==========================================
// JSON RESPONSE HELPER
// ==========================================

function jsonResponse($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// ==========================================
// CLOUDINARY UPLOAD HELPER
// ==========================================

function uploadToCloudinary($file_tmp_path, $public_id) {

    $cloud_url = getenv('CLOUDINARY_URL');

    if (!$cloud_url) {
        return ['error' => 'CLOUDINARY_URL not configured'];
    }

    if (!preg_match(
        '/cloudinary:\/\/([^:]+):(.+)@([^\/]+)/',
        $cloud_url,
        $matches
    )) {
        return ['error' => 'Invalid CLOUDINARY_URL format'];
    }

    $api_key = $matches[1];
    $api_secret = $matches[2];
    $cloud_name = $matches[3];

    $timestamp = time();

    $params_to_sign = "public_id=$public_id&timestamp=$timestamp";

    $signature = sha1($params_to_sign . $api_secret);

    $url = "https://api.cloudinary.com/v1_1/$cloud_name/auto/upload";

    $post_data = [
        'file' => new CURLFile($file_tmp_path),
        'api_key' => $api_key,
        'timestamp' => $timestamp,
        'public_id' => $public_id,
        'signature' => $signature
    ];

    $ch = curl_init($url);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $post_data,
        CURLOPT_TIMEOUT => 30
    ]);

    $response = curl_exec($ch);

    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    $curlError = curl_error($ch);

    curl_close($ch);

    if ($response === false) {
        return ['error' => $curlError ?: 'Cloudinary connection failed'];
    }

    $result = json_decode($response, true);

    if ($httpCode === 200 && isset($result['secure_url'])) {

        return [
            'success' => true,
            'url' => $result['secure_url']
        ];
    }

    return [
        'error' => $result['error']['message'] ?? 'Cloudinary upload failed'
    ];
}

// ==========================================
// REQUEST VALIDATION
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse([
        'success' => false,
        'message' => 'Invalid request method.'
    ], 405);
}

try {

    $db = (new Database())->getConnection();

    $action = $_POST['action'] ?? 'submit';

    $email = strtolower(trim($_POST['email'] ?? ''));

    $config_id = (int)($_POST['config_id'] ?? 0);

    // ==========================================
    // EMAIL VALIDATION
    // ==========================================

    if ($config_id <= 0 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {

        jsonResponse([
            'success' => false,
            'message' => 'Please provide a valid email and job ID.'
        ], 400);
    }

    // ==========================================
    // CHECK EXISTING APPLICATION
    // ==========================================

    $checkStmt = $db->prepare("
        SELECT id
        FROM ai_screening_results
        WHERE config_id = ?
        AND LOWER(TRIM(candidate_email)) = ?
        LIMIT 1
    ");

    $checkStmt->execute([
        $config_id,
        $email
    ]);

    $existingApplication = $checkStmt->fetch(PDO::FETCH_ASSOC);

    // ==========================================
    // AJAX EMAIL CHECK
    // ==========================================

    if ($action === 'check_email') {

        if ($existingApplication) {

            jsonResponse([
                'success' => false,
                'already_applied' => true,
                'message' => 'You have already applied for this position.'
            ]);
        }

        jsonResponse([
            'success' => true,
            'already_applied' => false,
            'message' => 'Email is available.'
        ]);
    }

    // ==========================================
    // BLOCK DUPLICATE APPLICATION
    // ==========================================

    if ($existingApplication) {

        jsonResponse([
            'success' => false,
            'already_applied' => true,
            'message' => 'You have already submitted your resume for this position. Multiple applications are not allowed.'
        ]);
    }

    // ==========================================
    // FORM DATA
    // ==========================================

    $name = trim($_POST['name'] ?? $_POST['full_name'] ?? '');

    $phone = trim($_POST['phone'] ?? '');

    if (empty($name)) {

        jsonResponse([
            'success' => false,
            'message' => 'Name is required.'
        ], 400);
    }

    // ==========================================
    // RESUME FILE VALIDATION
    // ==========================================

    if (
        !isset($_FILES['resume']) ||
        $_FILES['resume']['error'] !== UPLOAD_ERR_OK
    ) {

        jsonResponse([
            'success' => false,
            'message' => 'Resume file is required.'
        ], 400);
    }

    $file = $_FILES['resume'];

    if ($file['size'] > 10 * 1024 * 1024) {

        jsonResponse([
            'success' => false,
            'message' => 'Resume file must be smaller than 10MB.'
        ], 400);
    }

    $file_tmp_path = $file['tmp_name'];

    $original_name = basename($file['name']);

    $extension = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));

    // Current AI parser supports PDF only
    if ($extension !== 'pdf') {

        jsonResponse([
            'success' => false,
            'message' => 'Only PDF resumes are currently supported for AI screening.'
        ], 400);
    }

    // Verify actual uploaded file type
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($file_tmp_path);

    if ($mimeType !== 'application/pdf') {

        jsonResponse([
            'success' => false,
            'message' => 'Invalid PDF file.'
        ], 400);
    }

    // ==========================================
    // PDF TEXT EXTRACTION
    // ==========================================

    $resume_text = '';

    try {

        $parser = new Parser();

        $pdf = $parser->parseFile($file_tmp_path);

        $resume_text = $pdf->getText();

        $resume_text = mb_convert_encoding(
            $resume_text,
            'UTF-8',
            'UTF-8'
        );

        $resume_text = preg_replace(
            '/[\x00-\x08\x0B\x0C\x0E-\x1F]/',
            '',
            $resume_text
        );

        $resume_text = trim($resume_text);

        error_log("PDF Text Length: " . strlen($resume_text));

    } catch (Throwable $e) {

        error_log("PDF Parsing Error: " . $e->getMessage());
    }

    // ==========================================
    // CLOUDINARY UPLOAD
    // ==========================================

    $public_id = 'kormoshathi/resumes/resume_' .
                 time() . '_' . uniqid();

    $upload_result = uploadToCloudinary(
        $file_tmp_path,
        $public_id
    );

    if (!isset($upload_result['success'])) {

        error_log(
            "Cloudinary Error: " .
            json_encode($upload_result)
        );

        jsonResponse([
            'success' => false,
            'message' => 'Failed to upload resume. Please try again.'
        ], 500);
    }

    $resume_path = $upload_result['url'];

    // ==========================================
    // AI SCREENING CONFIGURATION
    // ==========================================

    $stmt = $db->prepare("
        SELECT required_skills, job_title
        FROM ai_screening_config
        WHERE id = ?
        LIMIT 1
    ");

    $stmt->execute([$config_id]);

    $job = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$job) {

        jsonResponse([
            'success' => false,
            'message' => 'The selected job opening does not exist.'
        ], 404);
    }

    $required_skills = $job['required_skills'] ?? '';

    $job_title = $job['job_title'] ?? 'Software Engineer';

    // ==========================================
    // GROQ AI SCREENING
    // ==========================================

    $api_key = getEnvValue('GROQ_API_KEY');

    $score = 50;

    $recommendation = 'review';

    $skills_found = 'None detected';

    $education = 'Not specified';

    $experience = 'Not specified';

    if (!empty($api_key) && !empty($resume_text)) {

        $prompt =
            "You are an expert HR AI. Analyze the following resume " .
            "for the job role: '$job_title'.\n" .

            "Required Skills: $required_skills.\n\n" .

            "Output a raw JSON object with exactly these 5 keys:\n" .

            "1. score: Integer (0-100).\n" .
            "2. recommendation: shortlist if score >= 80, " .
            "review if 40-79, reject if below 40.\n" .
            "3. skills_found: Comma-separated matched skills.\n" .
            "4. education: Highest degree found.\n" .
            "5. experience: Total years found.\n\n" .

            "Resume Text:\n" .
            substr($resume_text, 0, 4000);

        $data = [
            'model' => 'openai/gpt-oss-120b',

            'messages' => [
                [
                    'role' => 'user',
                    'content' => $prompt
                ]
            ],

            'temperature' => 0.1,

            'response_format' => [
                'type' => 'json_object'
            ]
        ];

        $json_payload = json_encode(
            $data,
            JSON_INVALID_UTF8_SUBSTITUTE |
            JSON_UNESCAPED_UNICODE
        );

        if ($json_payload !== false) {

            $ch = curl_init(
                'https://api.groq.com/openai/v1/chat/completions'
            );

            curl_setopt_array($ch, [

                CURLOPT_RETURNTRANSFER => true,

                CURLOPT_POST => true,

                CURLOPT_POSTFIELDS => $json_payload,

                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'Authorization: Bearer ' . $api_key
                ],

                CURLOPT_TIMEOUT => 30
            ]);

            $response = curl_exec($ch);

            $http_code = curl_getinfo(
                $ch,
                CURLINFO_HTTP_CODE
            );

            $curl_error = curl_error($ch);

            curl_close($ch);

            if (
                $response !== false &&
                $http_code >= 200 &&
                $http_code < 300
            ) {

                $ai_result = json_decode($response, true);

                $ai_content =
                    $ai_result['choices'][0]['message']['content'] ?? '';

                $ai_content = str_replace(
                    ['```json', '```'],
                    '',
                    $ai_content
                );

                $parsed = json_decode(
                    trim($ai_content),
                    true
                );

                if (is_array($parsed)) {

                    $score = max(
                        0,
                        min(100, (int)($parsed['score'] ?? 50))
                    );

                    $recommendation =
                        $score >= 80
                        ? 'shortlist'
                        : ($score < 40 ? 'reject' : 'review');

                    $skills_found =
                        $parsed['skills_found'] ?? 'None detected';

                    $education =
                        $parsed['education'] ?? 'Not specified';

                    $experience =
                        $parsed['experience'] ?? 'Not specified';

                } else {

                    error_log("Groq JSON parsing failed.");
                }

            } else {

                error_log(
                    "Groq API Error: HTTP $http_code | $curl_error"
                );
            }

        } else {

            error_log("JSON Encode Error: " . json_last_error_msg());
        }

    } else {

        error_log("Missing API key or empty resume text.");
    }

    // ==========================================
    // SAVE APPLICATION TO DATABASE
    // ==========================================

    $stmt = $db->prepare("
        INSERT INTO ai_screening_results
        (
            config_id,
            candidate_name,
            candidate_email,
            phone,
            resume_path,
            resume_text,
            match_score,
            recommendation,
            skills_found,
            education,
            experience,
            status,
            created_at
        )
        VALUES (
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW()
        )
    ");

    $stmt->execute([

        $config_id,

        $name,

        $email,

        $phone,

        $resume_path,

        $resume_text,

        $score,

        $recommendation,

        $skills_found,

        $education,

        $experience

    ]);

    // ==========================================
    // EMAIL NOTIFICATIONS
    // ==========================================

    $safe_name = htmlspecialchars(
        $name,
        ENT_QUOTES,
        'UTF-8'
    );

    $safe_job_title = htmlspecialchars(
        $job_title,
        ENT_QUOTES,
        'UTF-8'
    );

    // Application confirmation
    $confirm_subject = "Application Received - $job_title";

    $confirm_body = "
        <div style='font-family:Arial,sans-serif;max-width:600px;margin:auto;padding:20px;'>

            <h2 style='color:#356df3;'>
                Thank you for applying!
            </h2>

            <p>Dear <b>$safe_name</b>,</p>

            <p>
                We have received your resume for the position of
                <b>$safe_job_title</b>.
            </p>

            <p>We will get back to you shortly.</p>

            <br>

            <p>
                Best Regards,<br>
                HR Team - KormoShathi
            </p>

        </div>
    ";

    sendEmail(
        $email,
        $confirm_subject,
        $confirm_body
    );

    // ==========================================
    // SHORTLIST EMAIL
    // ==========================================

    if ($score >= 80) {

        $subject = "Interview Invitation - $job_title";

        $body = "
            <div style='font-family:Arial,sans-serif;max-width:600px;margin:auto;padding:20px;'>

                <h2 style='color:#10b981;'>
                    Congratulations!
                </h2>

                <p>Dear <b>$safe_name</b>,</p>

                <p>
                    Your profile is an excellent match for
                    <b>$safe_job_title</b>.
                </p>

                <p>
                    We would like to invite you for an interview.
                </p>

                <br>

                <p>
                    Best Regards,<br>
                    HR Team - KormoShathi
                </p>

            </div>
        ";

        sendEmail($email, $subject, $body);

    } elseif ($score < 40) {

        // Rejection email

        $subject = "Application Update - $job_title";

        $body = "
            <div style='font-family:Arial,sans-serif;max-width:600px;margin:auto;padding:20px;'>

                <h2 style='color:#ef4444;'>
                    Application Update
                </h2>

                <p>Dear <b>$safe_name</b>,</p>

                <p>
                    Thank you for applying for
                    <b>$safe_job_title</b>.
                </p>

                <p>
                    After reviewing your resume, we found that
                    your current profile does not sufficiently
                    match the requirements for this specific role.
                </p>

                <p>
                    We wish you the best in your future endeavors.
                </p>

                <br>

                <p>
                    Best Regards,<br>
                    HR Team - KormoShathi
                </p>

            </div>
        ";

        sendEmail($email, $subject, $body);
    }

    // ==========================================
    // SUCCESS RESPONSE
    // ==========================================

    jsonResponse([

        'success' => true,

        'already_applied' => false,

        'message' => 'Resume submitted and analyzed successfully.',

        'data' => [
            'score' => $score,
            'recommendation' => $recommendation
        ]

    ]);

} catch (PDOException $e) {

    error_log(
        "Resume Database Error: " . $e->getMessage()
    );

    // MySQL duplicate entry error
    if (
        isset($e->errorInfo[1]) &&
        (int)$e->errorInfo[1] === 1062
    ) {

        jsonResponse([

            'success' => false,

            'already_applied' => true,

            'message' => 'You have already applied for this position using this email address.'

        ], 409);
    }

    jsonResponse([
        'success' => false,
        'message' => 'Database error. Please try again later.'
    ], 500);

} catch (Throwable $e) {

    error_log(
        "Resume Submission Error: " . $e->getMessage()
    );

    jsonResponse([
        'success' => false,
        'message' => 'Something went wrong while processing your resume.'
    ], 500);
}

?>
