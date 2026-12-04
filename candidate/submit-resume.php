
<?php
$config_id = $_GET['config_id'] ?? $_GET['id'] ?? 1;
$config_id = max(1, (int)$config_id);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submit Resume - KormoShathi</title>

    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        body {
            background: #f5f7fb;
            min-height: 100vh;
            display: flex;
            align-items: center;
            font-family: 'DM Sans', sans-serif;
        }

        .container {
            max-width: 550px;
            margin: auto;
            padding: 20px;
        }

        .card {
            background: white;
            border-radius: 16px;
            box-shadow: 0 10px 30px rgba(26,43,70,0.08);
            border: none;
            overflow: hidden;
        }

        .card-header {
            background: linear-gradient(115deg, #356df3, #1d3d70);
            color: white;
            padding: 30px 20px;
            text-align: center;
            border: none;
        }

        .card-header h4 {
            font-family: 'Plus Jakarta Sans', sans-serif;
            font-weight: 800;
            margin: 0;
            font-size: 24px;
        }

        .card-header p {
            opacity: 0.9;
            margin: 5px 0 0;
            font-size: 14px;
        }

        .card-body {
            padding: 30px;
        }

        .form-label {
            font-weight: 600;
            color: #435168;
            font-size: 14px;
            margin-bottom: 8px;
        }

        .form-control {
            border-radius: 8px;
            border: 1px solid #e9edf3;
            padding: 12px 15px;
            background-color: #fbfcfe;
            font-size: 14px;
            transition: 0.2s;
        }

        .form-control:focus {
            border-color: #356df3;
            background-color: #fff;
            box-shadow: 0 0 0 3px rgba(53,109,243,0.1);
        }

        .btn-primary {
            background: #356df3;
            border: none;
            padding: 12px;
            font-weight: 600;
            border-radius: 8px;
            transition: 0.3s;
            font-size: 15px;
        }

        .btn-primary:hover {
            background: #2859d9;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(53,109,243,0.2);
        }

        .file-upload {
            border: 2px dashed #cbd5e1;
            padding: 25px 20px;
            text-align: center;
            border-radius: 10px;
            cursor: pointer;
            transition: 0.3s;
            background: #f8fafc;
        }

        .file-upload:hover {
            border-color: #356df3;
            background: #f4f8ff;
        }

        .file-upload i {
            font-size: 40px;
            color: #356df3;
            margin-bottom: 10px;
        }

        #fileInfo {
            display: none;
        }

        .alert {
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
        }

        #emailStatus {
            font-size: 12px;
            margin-top: 6px;
        }

        .success-icon {
            font-size: 55px;
            color: #198754;
        }

        @media (max-width: 576px) {
            .card-body {
                padding: 22px;
            }
        }
    </style>
</head>

<body>

<div class="container">
    <div class="card">

        <div class="card-header">
            <h4>
                <i class="fas fa-paper-plane me-2"></i>
                Submit Your Resume
            </h4>
            <p>Apply for current job openings</p>
        </div>

        <div class="card-body">

            <form id="resumeForm" enctype="multipart/form-data">

                <input
                    type="hidden"
                    name="config_id"
                    value="<?php echo htmlspecialchars((string)$config_id, ENT_QUOTES, 'UTF-8'); ?>"
                >

                <div class="mb-3">
                    <label class="form-label">
                        Full Name <span class="text-danger">*</span>
                    </label>

                    <input
                        type="text"
                        class="form-control"
                        name="name"
                        placeholder="Enter your full name"
                        required
                    >
                </div>

                <div class="mb-3">
                    <label class="form-label">
                        Email Address <span class="text-danger">*</span>
                    </label>

                    <input
                        type="email"
                        class="form-control"
                        name="email"
                        id="candidateEmail"
                        placeholder="Enter your email"
                        required
                    >

                    <div id="emailStatus"></div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Phone Number</label>

                    <input
                        type="text"
                        class="form-control"
                        name="phone"
                        placeholder="Enter your phone number"
                    >
                </div>

                <div class="mb-4">

                    <label class="form-label">
                        Upload Resume <span class="text-danger">*</span>
                    </label>

                    <div
                        class="file-upload"
                        id="uploadBox"
                        onclick="document.getElementById('resumeFile').click()"
                    >
                        <i class="fas fa-cloud-upload-alt"></i>

                        <p class="mt-2 mb-0 fw-bold">
                            Click to browse or drag & drop
                        </p>

                        <small class="text-muted">
                            PDF, DOC, DOCX (Max 10MB)
                        </small>

                        <input
                            type="file"
                            class="d-none"
                            name="resume"
                            id="resumeFile"
                            accept=".pdf,.doc,.docx,application/pdf"
                            required
                        >
                    </div>

                    <div id="fileInfo" class="mt-2">
                        <div class="alert alert-info d-flex align-items-center justify-content-between">

                            <span>
                                <i class="fas fa-file-pdf me-2"></i>
                                <span id="fileName">file.pdf</span>
                            </span>

                            <button
                                type="button"
                                class="btn btn-sm btn-outline-danger border-0"
                                onclick="removeFile(event)"
                            >
                                <i class="fas fa-times"></i>
                            </button>

                        </div>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100" id="submitBtn">
                    <i class="fas fa-paper-plane me-2"></i>
                    Submit Resume
                </button>

            </form>

            <div id="message" class="mt-3"></div>

        </div>
    </div>
</div>

<script>
const form = document.getElementById('resumeForm');
const emailInput = document.getElementById('candidateEmail');
const messageBox = document.getElementById('message');
const emailStatus = document.getElementById('emailStatus');
const fileInput = document.getElementById('resumeFile');
const uploadBox = document.getElementById('uploadBox');
const fileInfo = document.getElementById('fileInfo');
const submitBtn = document.getElementById('submitBtn');

const API_URL = '../api/submit-resume.php';

let checkingEmail = false;
let emailTimer = null;
let formLocked = false;

// Safe message display
function showMessage(type, title, message, icon) {

    messageBox.replaceChildren();

    const alert = document.createElement('div');
    alert.className = `alert alert-${type} text-center p-4`;

    const iconElement = document.createElement('i');
    iconElement.className = `${icon} fa-3x mb-3 d-block`;

    const heading = document.createElement('h5');
    heading.className = 'fw-bold';
    heading.textContent = title;

    const paragraph = document.createElement('p');
    paragraph.className = 'mb-0';
    paragraph.textContent = message;

    alert.append(iconElement, heading, paragraph);
    messageBox.appendChild(alert);
}

// Lock form permanently for this page
function lockForm(type, title, message) {

    formLocked = true;
    form.style.display = 'none';

    showMessage(
        type,
        title,
        message,
        type === 'success'
            ? 'fas fa-check-circle text-success'
            : 'fas fa-exclamation-circle text-warning'
    );
}

// Resume file selection
fileInput.addEventListener('change', function() {

    if (!this.files.length) return;

    const file = this.files[0];

    const allowedExtensions = ['pdf', 'doc', 'docx'];
    const extension = file.name.split('.').pop().toLowerCase();

    if (!allowedExtensions.includes(extension)) {
        alert('Only PDF, DOC and DOCX files are allowed.');
        this.value = '';
        return;
    }

    if (file.size > 10 * 1024 * 1024) {
        alert('Maximum file size is 10MB.');
        this.value = '';
        return;
    }

    document.getElementById('fileName').textContent = file.name;

    fileInfo.style.display = 'block';
    uploadBox.style.display = 'none';
});

// Remove selected file
function removeFile(event) {

    event.stopPropagation();

    fileInput.value = '';

    fileInfo.style.display = 'none';
    uploadBox.style.display = 'block';
}

// Check email when candidate leaves email field
emailInput.addEventListener('blur', function() {

    clearTimeout(emailTimer);

    emailTimer = setTimeout(checkEmail, 200);
});

async function checkEmail() {

    if (formLocked) return;

    const email = emailInput.value.trim().toLowerCase();
    const configId = form.querySelector('[name="config_id"]').value;

    if (!email || !emailInput.validity.valid) {
        emailStatus.textContent = '';
        return;
    }

    checkingEmail = true;

    emailStatus.className = 'text-primary';
    emailStatus.textContent = 'Checking application status...';

    try {

        const formData = new FormData();

        formData.append('action', 'check_email');
        formData.append('email', email);
        formData.append('config_id', configId);

        const response = await fetch(API_URL, {
            method: 'POST',
            body: formData
        });

        const result = await response.json();

        // Email might have changed during the request
        if (emailInput.value.trim().toLowerCase() !== email) {
            return;
        }

        if (result.already_applied) {

            emailStatus.textContent = '';

            lockForm(
                'warning',
                'Already Applied!',
                'You have already submitted your resume for this position using this email address. Multiple applications are not allowed.'
            );

        } else if (result.success) {

            emailStatus.className = 'text-success';
            emailStatus.textContent = '✓ This email is available for application.';

        } else {

            emailStatus.className = 'text-danger';
            emailStatus.textContent = result.message || 'Could not verify email.';
        }

    } catch (error) {

        emailStatus.className = 'text-danger';
        emailStatus.textContent = 'Could not check email. You can still submit your application.';

    } finally {
        checkingEmail = false;
    }
}

// Submit application
form.addEventListener('submit', async function(e) {

    e.preventDefault();

    if (formLocked || submitBtn.disabled) return;

    const selectedFile = fileInput.files[0];

    if (!selectedFile) {
        alert('Please upload your resume.');
        return;
    }

    if (selectedFile.size > 10 * 1024 * 1024) {
        alert('Maximum file size is 10MB.');
        return;
    }

    const formData = new FormData(form);

    const originalText = submitBtn.innerHTML;

    submitBtn.disabled = true;
    submitBtn.innerHTML =
        '<i class="fas fa-spinner fa-spin me-2"></i>Submitting...';

    messageBox.innerHTML = '';

    try {

        const response = await fetch(API_URL, {
            method: 'POST',
            body: formData
        });

        const result = await response.json();

        if (result.success) {

            lockForm(
                'success',
                'Application Submitted!',
                'Your resume has been received successfully. Thank you for applying. You cannot submit another application for this position using the same email address.'
            );

        } else if (result.already_applied) {

            lockForm(
                'warning',
                'Already Applied!',
                result.message
            );

        } else {

            showMessage(
                'danger',
                'Submission Failed',
                result.message || 'Something went wrong. Please try again.',
                'fas fa-times-circle text-danger'
            );

            submitBtn.disabled = false;
            submitBtn.innerHTML = originalText;
        }

    } catch (error) {

        showMessage(
            'danger',
            'Connection Error',
            'Unable to connect to the server. Please try again.',
            'fas fa-exclamation-circle text-danger'
        );

        submitBtn.disabled = false;
        submitBtn.innerHTML = originalText;
    }
});
</script>

</body>
</html>
