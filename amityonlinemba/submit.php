<?php
/**
 * DegreeDrishti - Amity Online MBA landing page (amityonlinemba.degreedrishti.com)
 * Handles the hero form, the popup form and the chatbot on this landing page.
 *
 * Leads are stored in the main website database (popup_enquiries table),
 * using the same config as the main site's API.
 */

$configCandidates = [
    __DIR__ . '/../api/config.php',
    __DIR__ . '/../public_html/api/config.php',
];
$configFile = null;
foreach ($configCandidates as $candidate) {
    if (is_file($candidate)) {
        $configFile = $candidate;
        break;
    }
}
if ($configFile === null) {
    error_log('Amity MBA LP: main site api/config.php not found');
    http_response_code(500);
    exit('Service temporarily unavailable. Please try again later.');
}
require_once $configFile;

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: /', true, 303);
    exit();
}

function lp_field($key) {
    return isset($_POST[$key]) ? trim((string) $_POST[$key]) : '';
}

function lp_clean($value, $maxLength) {
    return mb_substr(htmlspecialchars(strip_tags($value)), 0, $maxLength);
}

function lp_fail($message) {
    http_response_code(400);
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="robots" content="noindex, nofollow">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Please check your details</title></head>'
        . '<body style="font-family:Segoe UI,sans-serif;text-align:center;padding:60px 20px;color:#1f3b6d">'
        . '<h2>' . htmlspecialchars($message) . '</h2>'
        . '<p><a href="javascript:history.back()" style="color:#1f3b6d">&larr; Go back and try again</a></p>'
        . '</body></html>';
    exit();
}

// Hero/popup forms send "state"; the chatbot sends "city" and "current_url"
$isChatbot = lp_field('city') !== '' || lp_field('current_url') !== '';

$name    = lp_field('name');
$email   = lp_field('email');
$mobile  = preg_replace('/\D/', '', lp_field('mobile'));
$program = lp_field('program');
$region  = $isChatbot ? lp_field('city') : lp_field('state');
$pageUrl = $isChatbot ? lp_field('current_url') : lp_field('page_url');

if ($name === '' || !preg_match('/^[a-zA-Z ]{2,50}$/', $name)) {
    lp_fail('Please enter a valid name.');
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    lp_fail('Please enter a valid email address.');
}
if (!preg_match('/^[6-9][0-9]{9}$/', $mobile)) {
    lp_fail('Please enter a valid 10 digit mobile number starting with 6-9.');
}
if ($program === '') {
    lp_fail('Please select a course.');
}

$utmKeys = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_adgroup', 'utm_term', 'utm_keyword', 'utm_content', 'utm_creative', 'gclid'];
$utm = [];
foreach ($utmKeys as $key) {
    $value = lp_field($key);
    if ($value !== '') {
        $utm[$key] = lp_clean($value, 200);
    }
}

$fullName    = lp_clean($name, 100);
$email       = lp_clean($email, 100);
$countryCode = '+91';
$fullPhone   = $countryCode . $mobile;
$program     = lp_clean($program, 100);
$region      = lp_clean($region, 100);
$pageUrl     = lp_clean($pageUrl !== '' ? $pageUrl : 'https://amityonlinemba.degreedrishti.com/', 500);
$university  = 'Amity University Online';

// Compact summary for the 200-char `source` column; full UTM data is kept in page_url
$sourceParts = ['amityonlinemba LP (' . ($isChatbot ? 'chatbot' : 'form') . ')'];
if ($region !== '') {
    $sourceParts[] = ($isChatbot ? 'City: ' : 'State: ') . $region;
}
$utmSummary = array_filter([
    $utm['utm_source'] ?? '',
    $utm['utm_medium'] ?? '',
    $utm['utm_campaign'] ?? '',
]);
if ($utmSummary) {
    $sourceParts[] = 'UTM: ' . implode('/', $utmSummary);
}
$source = mb_substr(implode(' | ', $sourceParts), 0, 200);

try {
    $pdo = getDBConnection();

    $stmt = $pdo->prepare("
        INSERT INTO popup_enquiries
            (full_name, email, country_code, phone, full_phone, course_interest, university, source, form_type, page_url, created_at, status)
        VALUES
            (:full_name, :email, :country_code, :phone, :full_phone, :course_interest, :university, :source, 'enquiry', :page_url, NOW(), 'pending')
    ");
    $stmt->execute([
        ':full_name'       => $fullName,
        ':email'           => $email,
        ':country_code'    => $countryCode,
        ':phone'           => $mobile,
        ':full_phone'      => $fullPhone,
        ':course_interest' => $program,
        ':university'      => $university,
        ':source'          => $source,
        ':page_url'        => $pageUrl,
    ]);
    $leadId = $pdo->lastInsertId();
} catch (PDOException $e) {
    error_log('Amity MBA LP DB error: ' . $e->getMessage());
    http_response_code(500);
    exit('Something went wrong while submitting your details. Please try again later.');
}

$utmLines = '';
foreach ($utm as $key => $value) {
    $utmLines .= "$key: $value\n";
}
$emailBody = "New Amity Online MBA Landing Page Lead:

Name: $fullName
Email: $email
Phone: $fullPhone
Course: $program
" . ($isChatbot ? 'City' : 'State') . ": $region
Source: " . ($isChatbot ? 'Chatbot' : 'Form') . "
Page URL: $pageUrl
$utmLines
Lead ID: $leadId
Submitted at: " . date('Y-m-d H:i:s') . "
";
$headers  = "From: noreply@degreedrishti.com\r\n";
$headers .= "Reply-To: $email\r\n";
$headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
@mail(ADMIN_EMAIL, "New Amity MBA LP Lead - $fullName", $emailBody, $headers);

header('Location: thankyou.html', true, 303);
exit();
