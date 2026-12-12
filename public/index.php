<?php
declare(strict_types=1);

umask(0077);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store, private');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; font-src 'self'; connect-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

require dirname(__DIR__) . '/app/bootstrap.php';

/** Read scalar form fields only; arrays are rejected rather than coerced. */
function formField(string $key): string
{
    $value = $_POST[$key] ?? '';
    if (!is_string($value)) {
        throw new InvalidArgumentException('Malformed form field.');
    }
    return $value;
}

function redirectTo(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

try {
    $app = bootstrap();
    $basePath = $app->basePath();
    $requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    if (!in_array($requestPath, [$basePath . '/', $basePath . '/index.php', $basePath === '' ? '/' : $basePath], true)) {
        http_response_code(404);
        echo 'Halaman tidak ditemukan.';
        exit;
    }
    if ($app->environment !== 'development') {
        if (($_SERVER['HTTPS'] ?? '') !== 'on' && ($_SERVER['HTTPS'] ?? '') !== '1') {
            http_response_code(400);
            echo '<!doctype html><html lang="id"><meta charset="utf-8"><title>HTTPS diperlukan</title>'
                . '<h1>Koneksi HTTPS diperlukan</h1><p>Administrator perlu memeriksa konfigurasi HTTPS server.</p></html>';
            exit;
        }
        header('Strict-Transport-Security: max-age=31536000');
    }
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, ['GET', 'POST'], true)) {
        header('Allow: GET, POST');
        http_response_code(405);
        echo 'Metode request tidak didukung.';
        exit;
    }
    if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 16384) {
        http_response_code(413);
        echo 'Form terlalu besar.';
        exit;
    }
    $page = $_GET['page'] ?? 'home';
    if (!is_string($page) || !in_array($page, ['home', 'login', 'forgot', 'reset', 'logout', 'admin'], true)) {
        http_response_code(404);
        echo 'Halaman tidak ditemukan.';
        exit;
    }
    $auth = new Auth($app);
    $auth->startSession();
    $user = $auth->user();
    if ($page === 'home') {
        if ($method !== 'GET') {
            header('Allow: GET');
            http_response_code(405);
            echo 'Metode request tidak didukung.';
            exit;
        }
        require dirname(__DIR__) . '/templates/landing.php';
        exit;
    }
    if ($page === 'login' && $user !== null && $method === 'GET') {
        redirectTo($app->url('admin'));
    }
    if ($page === 'admin') {
        if ($user === null) {
            redirectTo($app->url());
        }
        if ($user['role'] !== 'system_admin') {
            http_response_code(403);
            echo 'Anda tidak memiliki akses admin sistem.';
            exit;
        }
        $navigation = adminNavigation();
        $sections = array_merge(...array_values($navigation));
        $section = $_GET['section'] ?? 'dashboard';
        if (!is_string($section) || !isset($sections[$section]) || ($sections[$section]['later'] ?? false)) {
            http_response_code(404);
            echo 'Menu tidak tersedia.';
            exit;
        }
        $adminActions = [
            'ai' => ['create_ai_brief', 'generate_ai', 'save_ai_content', 'generate_image', 'attach_image'],
            'content' => ['create_content', 'update_content', 'delete_content', 'submit_review'],
            'templates' => ['save_template', 'archive_template', 'restore_template'],
            'approvals' => ['approve_content', 'request_revision'],
            'queue' => ['schedule_content', 'unschedule_content', 'mark_published', 'mark_failed', 'retry_content', 'cancel_content'],
            'publications' => ['retry_content'],
            'accounts' => ['save_account', 'delete_account'],
            'companies' => ['save_company', 'activate_company', 'deactivate_company'],
            'brands' => ['save_brand'],
            'users' => ['create_user', 'activate_user', 'deactivate_user', 'send_reset', 'rename_user'],
            'settings' => ['change_password'],
            'calendar' => ['create_content', 'delete_content', 'automation_enable', 'automation_disable', 'generate_ideas'],
            'campaigns' => ['create_campaign', 'update_campaign', 'archive_campaign', 'assign_content'],
        ];
        if ($method === 'POST' && (!is_string($_POST['action'] ?? null)
            || !in_array($_POST['action'], $adminActions[$section] ?? [], true))) {
            header('Allow: GET');
            http_response_code(405);
            echo 'Tindakan pada menu admin tidak tersedia.';
            exit;
        }
        if ($section === 'ai') {
            $_SESSION['ai_image_key'] ??= bin2hex(random_bytes(32));
            $_SESSION['ai_creation_key'] ??= bin2hex(random_bytes(32));
            $aiForm = ['title' => '', 'brief' => '', 'audience' => '', 'tone' => 'Profesional dan ramah',
                'facts' => '', 'company_id' => '', 'campaign_id' => '', 'media_type' => 'text',
                'creation_key' => $_SESSION['ai_creation_key']];
            $aiPlatforms = ['instagram'];
            $aiFormOpen = false;
            $companyInput = $_GET['company'] ?? 'all';
            $detailInput = $_GET['id'] ?? null;
            try {
                if (!is_string($companyInput) || ($companyInput !== 'all' && !preg_match('/\A[1-9][0-9]{0,8}\z/', $companyInput))
                    || ($detailInput !== null && (!is_string($detailInput) || !preg_match('/\A[1-9][0-9]{0,8}\z/', $detailInput)))) {
                    throw new InvalidArgumentException('Filter perusahaan atau ID brief tidak valid.');
                }
                $studioData = (new AiStudio($app))->snapshot($companyInput === 'all' ? null : (int) $companyInput,
                    $detailInput === null ? null : (int) $detailInput);
                $imageService = new AiImages($app);
                $aiImages = $studioData['detail'] === null ? [] : $imageService->listing((int) $studioData['detail']['id']);
                if (isset($_GET['image'])) {
                    $imageInput = $_GET['image'];
                    if ($method !== 'GET' || $studioData['detail'] === null || !is_string($imageInput)
                        || !preg_match('/\A[1-9][0-9]{0,8}\z/', $imageInput)
                        || (isset($_GET['image_download']) && $_GET['image_download'] !== '1')) {
                        throw new InvalidArgumentException('Gambar tidak valid.');
                    }
                    $file = $imageService->file((int) $studioData['detail']['id'], (int) $imageInput);
                    header('Content-Type: ' . $file['mime']);
                    header('Content-Length: ' . filesize($file['path']));
                    header('Content-Disposition: ' . (isset($_GET['image_download']) ? 'attachment' : 'inline')
                        . '; filename="studio-image-' . (int) $imageInput . '.' . $file['extension'] . '"');
                    if (readfile($file['path']) === false) {
                        throw new RuntimeException('Cannot serve generated image.');
                    }
                    exit;
                }
                if (isset($_GET['download'])) {
                    if ($method !== 'GET' || $_GET['download'] !== '1' || $studioData['detail'] === null) {
                        throw new InvalidArgumentException('Ekspor tidak tersedia.');
                    }
                    $export = AiStudio::export($studioData['detail']);
                    header('Content-Type: text/plain; charset=UTF-8');
                    header('Content-Disposition: attachment; filename="studio-ai-' . (int) $studioData['detail']['id'] . '.txt"');
                    echo $export;
                    exit;
                }
            } catch (InvalidArgumentException $validationError) {
                http_response_code(400);
                if ($method === 'POST' || isset($_GET['image']) || isset($_GET['download'])) {
                    echo escape($validationError->getMessage());
                    exit;
                }
                // Keep the admin layout and fall back to the brief history instead of a bare error page.
                $filterError = $validationError->getMessage() . ' Menampilkan riwayat Studio AI.';
                $companyScope = is_string($companyInput) && preg_match('/\A[1-9][0-9]{0,8}\z/', $companyInput) ? (int) $companyInput : null;
                try {
                    $studioData = (new AiStudio($app))->snapshot($companyScope, null);
                } catch (InvalidArgumentException) {
                    $studioData = (new AiStudio($app))->snapshot(null, null);
                }
                $aiImages = [];
            }
            $aiBrands = (new BrandProfiles($app))->all();
            $brandForCompany = $aiBrands[(int) ($studioData['selected_company']['id'] ?? 0)] ?? null;
            if ($method === 'GET' && $brandForCompany !== null) {
                $aiForm['audience'] = $brandForCompany['audience'] !== '' ? mb_substr($brandForCompany['audience'], 0, 500) : $aiForm['audience'];
                $aiForm['tone'] = $brandForCompany['voice'] !== '' ? mb_substr($brandForCompany['voice'], 0, 200) : $aiForm['tone'];
            }
        }
        if (in_array($section, ['calendar', 'content'], true)) {
            $_SESSION['content_creation_key'] ??= bin2hex(random_bytes(32));
            $contentForm = [
                'title' => '', 'brief' => '', 'company_id' => '', 'format' => 'unspecified',
                'status' => 'idea', 'planned_at' => '', 'creation_key' => $_SESSION['content_creation_key'], 'campaign_id' => '',
                'template_id' => '',
            ];
            $contentFormOpen = false;
        }
        if ($section === 'content') {
            $contentEdit = false;
            $companyInput = $_GET['company'] ?? 'all';
            $campaignInput = $_GET['campaign'] ?? 'all';
            $statusInput = $_GET['status'] ?? 'all';
            $searchInput = $_GET['q'] ?? '';
            $listPageInput = $_GET['p'] ?? '1';
            $detailInput = $_GET['id'] ?? null;
            try {
                foreach ([$companyInput, $campaignInput] as $filter) {
                    if (!is_string($filter) || ($filter !== 'all' && !preg_match('/\A[1-9][0-9]{0,8}\z/', $filter))) {
                        throw new InvalidArgumentException('Filter perusahaan atau kampanye tidak valid.');
                    }
                }
                if (!is_string($statusInput) || !is_string($searchInput)
                    || !is_string($listPageInput) || !preg_match('/\A[1-9][0-9]{0,5}\z/', $listPageInput)
                    || ($detailInput !== null && (!is_string($detailInput) || !preg_match('/\A[1-9][0-9]{0,8}\z/', $detailInput)))) {
                    throw new InvalidArgumentException('Filter atau ID konten tidak valid.');
                }
                $contentData = (new ContentLibrary($app))->snapshot(
                    $companyInput === 'all' ? null : (int) $companyInput, $statusInput,
                    $campaignInput === 'all' ? null : (int) $campaignInput, trim($searchInput),
                    (int) $listPageInput, $detailInput === null ? null : (int) $detailInput,
                );
                $contentVersion = $contentData['detail']['version'] ?? null;
                if ($method === 'GET' && isset($_GET['edit'])) {
                    $detail = $contentData['detail'];
                    if ($_GET['edit'] !== '1' || $detail === null
                        || !isset(ContentEditor::INITIAL_STATUSES[$detail['status']]) || $detail['company_status'] !== 'active') {
                        throw new InvalidArgumentException('Konten ini tidak dapat diedit.');
                    }
                    foreach (['title', 'brief', 'company_id', 'format', 'status', 'campaign_id'] as $field) {
                        $contentForm[$field] = (string) ($detail[$field] ?? '');
                    }
                    $contentForm['planned_at'] = $detail['planned_at'] === null ? ''
                        : (new DateTimeImmutable('@' . $detail['planned_at']))
                            ->setTimezone(new DateTimeZone($detail['company_timezone']))->format('Y-m-d\TH:i');
                    $contentEdit = true;
                    $contentFormOpen = true;
                } elseif ($method === 'GET' && $contentData['selected_campaign'] !== null
                    && $contentData['selected_campaign']['status'] !== 'archived') {
                    $contentForm['company_id'] = (string) $contentData['selected_campaign']['company_id'];
                    $contentForm['campaign_id'] = (string) $contentData['selected_campaign']['id'];
                }
            } catch (InvalidArgumentException $validationError) {
                http_response_code(400);
                if ($method === 'POST') {
                    echo escape($validationError->getMessage());
                    exit;
                }
                $editRejected = isset($contentData) && isset($_GET['edit']);
                $contentEdit = false;
                $contentFormOpen = false;
                if ($editRejected) {
                    $filterError = 'Konten ini tidak dapat diedit. Hanya Ide dan Brief dari perusahaan aktif yang dapat diubah.';
                } else {
                    $filterError = $validationError->getMessage() . ' Filter disesuaikan agar daftar tetap dapat ditampilkan.';
                    $library = new ContentLibrary($app);
                    $safeCompany = is_string($companyInput) && preg_match('/\A[1-9][0-9]{0,8}\z/', $companyInput) ? (int) $companyInput : null;
                    $safeStatus = is_string($statusInput) && isset(Dashboard::STATUSES[$statusInput]) ? $statusInput : 'all';
                    $safeSearch = is_string($searchInput) && mb_strlen($searchInput) <= 200 && !str_contains($searchInput, "\0") ? trim($searchInput) : '';
                    try {
                        $contentData = $library->snapshot($safeCompany, $safeStatus, null, $safeSearch, 1, null);
                    } catch (InvalidArgumentException) {
                        $contentData = $library->snapshot(null, 'all', null, '', 1, null);
                    }
                    $contentVersion = null;
                }
            }
            if ($method === 'GET' && !$contentEdit && isset($_GET['template'])) {
                $templateInput = $_GET['template'];
                $template = is_string($templateInput) && preg_match('/\A[1-9][0-9]{0,8}\z/', $templateInput)
                    ? (new ContentTemplates($app))->find((int) $templateInput) : null;
                if ($template === null || $template['status'] !== 'active') {
                    http_response_code(400);
                    $filterError = 'Template tidak tersedia atau sudah diarsipkan.';
                } else {
                    $contentForm['brief'] = ContentTemplates::briefFrom($template);
                    $contentForm['format'] = $template['format'];
                    $contentForm['template_id'] = (string) $template['id'];
                    if ($template['company_id'] !== null) {
                        $contentForm['company_id'] = (string) $template['company_id'];
                    }
                    $contentFormOpen = true;
                    $templateNotice = 'Brief diisi dari template "' . $template['name'] . '". Lengkapi judul lalu simpan.';
                }
            }
            $reviewHistory = isset($contentData['detail']) && $contentData['detail'] !== null
                ? (new Approvals($app))->history((int) $contentData['detail']['id']) : [];
        }
        $idPattern = '/\A[1-9][0-9]{0,8}\z/';
        if (in_array($section, ['media', 'templates', 'approvals', 'queue', 'publications', 'accounts', 'brands', 'reports'], true)) {
            $companyInput = $_GET['company'] ?? 'all';
            $companyScope = is_string($companyInput) && preg_match($idPattern, $companyInput) ? (int) $companyInput : null;
            $editorialCompanies = (new Dashboard($app))->companies();
            $selectedCompany = null;
            foreach ($editorialCompanies as $company) {
                if ((int) $company['id'] === $companyScope) {
                    $selectedCompany = $company;
                }
            }
            if ($companyInput !== 'all' && $selectedCompany === null) {
                http_response_code(400);
                $filterError = 'Perusahaan yang dipilih tidak tersedia. Menampilkan semua perusahaan.';
                $companyScope = null;
            }
        }
        if ($section === 'media') {
            $mediaFilters = [];
            foreach (['platform' => 'all', 'ratio' => 'all', 'usage' => 'all', 'p' => '1'] as $key => $default) {
                $value = $_GET[$key] ?? $default;
                $mediaFilters[$key] = is_string($value) ? $value : $default;
            }
            try {
                if (!preg_match('/\A[1-9][0-9]{0,4}\z/', $mediaFilters['p'])) {
                    throw new InvalidArgumentException('Halaman galeri tidak valid.');
                }
                $mediaData = (new MediaLibrary($app))->listing($companyScope, $mediaFilters['platform'],
                    $mediaFilters['ratio'], $mediaFilters['usage'], (int) $mediaFilters['p']);
            } catch (InvalidArgumentException $validationError) {
                http_response_code(400);
                $filterError = $validationError->getMessage() . ' Filter direset.';
                $mediaFilters = ['platform' => 'all', 'ratio' => 'all', 'usage' => 'all', 'p' => '1'];
                $mediaData = (new MediaLibrary($app))->listing($companyScope, 'all', 'all', 'all', 1);
            }
        }
        if ($section === 'templates') {
            $_SESSION['template_creation_key'] ??= bin2hex(random_bytes(32));
            $templateService = new ContentTemplates($app);
            $templateForm = ['name' => '', 'company_id' => '', 'platform' => 'instagram', 'format' => 'image',
                'body' => '', 'hashtags' => '', 'notes' => '', 'creation_key' => $_SESSION['template_creation_key']];
            $templateFormOpen = false;
            $templateEdit = null;
            $templateStatus = is_string($_GET['status'] ?? null) ? $_GET['status'] : 'active';
            $templateSearch = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
            try {
                $templateItems = $templateService->listing($companyScope, $templateStatus, $templateSearch);
            } catch (InvalidArgumentException $validationError) {
                http_response_code(400);
                $filterError = $validationError->getMessage() . ' Filter direset.';
                $templateStatus = 'active';
                $templateSearch = '';
                $templateItems = $templateService->listing($companyScope, 'active', '');
            }
            if (isset($_GET['edit'])) {
                $editInput = $_GET['edit'];
                $templateEdit = is_string($editInput) && preg_match($idPattern, $editInput) ? $templateService->find((int) $editInput) : null;
                if ($templateEdit === null || $templateEdit['status'] !== 'active') {
                    http_response_code(400);
                    $filterError = 'Template tidak ditemukan atau sudah diarsipkan sehingga tidak dapat diedit.';
                    $templateEdit = null;
                } else {
                    foreach (['name', 'platform', 'format', 'body', 'hashtags', 'notes'] as $field) {
                        $templateForm[$field] = (string) $templateEdit[$field];
                    }
                    $templateForm['company_id'] = (string) ($templateEdit['company_id'] ?? '');
                    $templateFormOpen = true;
                }
            } elseif ($selectedCompany !== null) {
                $templateForm['company_id'] = (string) $selectedCompany['id'];
            }
        }
        if ($section === 'approvals') {
            $approvalTab = is_string($_GET['tab'] ?? null) ? $_GET['tab'] : 'pending_review';
            if (!isset(Approvals::TABS[$approvalTab])) {
                http_response_code(400);
                $filterError = 'Tab persetujuan tidak dikenal. Menampilkan antrean yang menunggu review.';
                $approvalTab = 'pending_review';
            }
            $approvalData = (new Approvals($app))->queue($companyScope, $approvalTab);
        }
        $intInput = static fn (string $key): ?int => is_string($_GET[$key] ?? null) && preg_match('/\A[1-9][0-9]{0,8}\z/', $_GET[$key]) ? (int) $_GET[$key] : null;
        if ($section === 'queue') {
            $queueData = (new Publishing($app))->queue($companyScope);
            $queueBack = $app->url('admin') . '&' . http_build_query(['section' => 'queue', 'company' => $selectedCompany['id'] ?? 'all']);
            $queueOpen = $intInput('id');
        }
        if ($section === 'publications') {
            $historyFilter = is_string($_GET['filter'] ?? null) ? $_GET['filter'] : 'all';
            $historyPage = $intInput('p') ?? 1;
            try {
                $historyData = (new Publishing($app))->history($companyScope, $historyFilter, $historyPage);
            } catch (InvalidArgumentException $validationError) {
                http_response_code(400);
                $filterError = $validationError->getMessage() . ' Filter direset.';
                $historyFilter = 'all';
                $historyData = (new Publishing($app))->history($companyScope, 'all', 1);
            }
        }
        if ($section === 'accounts') {
            $accountService = new ChannelAccounts($app);
            $accountItems = $accountService->listing($companyScope);
            $accountForm = ['company_id' => (string) ($selectedCompany['id'] ?? ''), 'platform' => 'instagram', 'account_id' => '',
                'display_name' => '', 'connection_status' => 'needs_authorization'];
            $accountEdit = null;
            $accountFormOpen = false;
            if (isset($_GET['edit'])) {
                $accountEdit = $intInput('edit') === null ? null : $accountService->find($intInput('edit'));
                if ($accountEdit === null) {
                    http_response_code(400);
                    $filterError = 'Akun kanal tidak ditemukan.';
                } else {
                    foreach (array_keys($accountForm) as $field) {
                        $accountForm[$field] = (string) $accountEdit[$field];
                    }
                    $accountFormOpen = true;
                }
            }
        }
        if ($section === 'companies') {
            $companyService = new CompanyDirectory($app);
            $companyItems = $companyService->listing();
            $companyForm = ['name' => '', 'timezone' => 'Asia/Jakarta'];
            $companyEdit = null;
            $companyFormOpen = false;
            if (isset($_GET['edit'])) {
                $companyEdit = $intInput('edit') === null ? null : $companyService->find($intInput('edit'));
                if ($companyEdit === null) {
                    http_response_code(400);
                    $filterError = 'Perusahaan tidak ditemukan.';
                } else {
                    $companyForm = ['name' => $companyEdit['name'], 'timezone' => $companyEdit['timezone']];
                    $companyFormOpen = true;
                }
            }
        }
        if ($section === 'brands') {
            $brandProfiles = (new BrandProfiles($app))->all();
            $brandCompany = $selectedCompany ?? ($editorialCompanies[0] ?? null);
            $brandProfile = $brandCompany === null ? null : ($brandProfiles[(int) $brandCompany['id']] ?? null);
            $brandForm = [];
            foreach (array_merge(array_keys(BrandProfiles::FIELDS), ['website', 'primary_color', 'secondary_color']) as $field) {
                $brandForm[$field] = (string) ($brandProfile[$field] ?? '');
            }
        }
        if ($section === 'users') {
            $userService = new UserDirectory($app);
            $userItems = $userService->listing();
            $userForm = ['name' => '', 'email' => ''];
            $userFormOpen = false;
            $userResetLink = is_string($_SESSION['user_reset_link'] ?? null) ? $_SESSION['user_reset_link'] : null;
            unset($_SESSION['user_reset_link']);
        }
        if ($section === 'reports') {
            $jakarta = new DateTimeZone('Asia/Jakarta');
            $reportFrom = is_string($_GET['from'] ?? null) ? $_GET['from'] : (new DateTimeImmutable('first day of this month', $jakarta))->format('Y-m-d');
            $reportTo = is_string($_GET['to'] ?? null) ? $_GET['to'] : (new DateTimeImmutable('today', $jakarta))->format('Y-m-d');
            try {
                [$reportStart, $reportEnd] = Reports::range($reportFrom, $reportTo);
            } catch (InvalidArgumentException $validationError) {
                http_response_code(400);
                $filterError = $validationError->getMessage() . ' Menampilkan bulan berjalan.';
                $reportFrom = (new DateTimeImmutable('first day of this month', $jakarta))->format('Y-m-d');
                $reportTo = (new DateTimeImmutable('today', $jakarta))->format('Y-m-d');
                [$reportStart, $reportEnd] = Reports::range($reportFrom, $reportTo);
            }
            if (($_GET['download'] ?? null) === 'csv' && !isset($filterError) && $method === 'GET') {
                (new Reports($app))->exportCsv($companyScope, $reportStart, $reportEnd);
                exit;
            }
            $reportData = (new Reports($app))->snapshot($companyScope, $reportStart, $reportEnd);
        }
        if ($section === 'audit') {
            $auditGroup = is_string($_GET['group'] ?? null) ? $_GET['group'] : 'all';
            $auditActor = $intInput('actor');
            $auditFrom = is_string($_GET['from'] ?? null) ? $_GET['from'] : '';
            $auditTo = is_string($_GET['to'] ?? null) ? $_GET['to'] : '';
            $auditService = new AuditLog($app);
            try {
                $jakarta = new DateTimeZone('Asia/Jakarta');
                $auditStart = $auditFrom === '' ? null : Input::date($auditFrom, $jakarta, 'Tanggal awal');
                $auditEnd = $auditTo === '' ? null : Input::date($auditTo, $jakarta, 'Tanggal akhir')->modify('+1 day');
                $auditData = $auditService->listing($auditGroup, $auditActor, $auditStart, $auditEnd, $intInput('p') ?? 1);
            } catch (InvalidArgumentException $validationError) {
                http_response_code(400);
                $filterError = $validationError->getMessage() . ' Filter direset.';
                $auditGroup = 'all';
                $auditActor = null;
                $auditFrom = $auditTo = '';
                $auditData = $auditService->listing('all', null, null, null, 1);
            }
            $auditUsers = (new UserDirectory($app))->listing();
        }
        if ($section === 'settings') {
            $systemStatus = (new SystemStatus($app))->snapshot();
        }
        if ($section === 'campaigns') {
            $_SESSION['campaign_creation_key'] ??= bin2hex(random_bytes(32));
            $campaignForm = ['name' => '', 'objective' => '', 'theme' => '', 'company_id' => '',
                'start_date' => '', 'end_date' => '', 'status' => 'draft', 'creation_key' => $_SESSION['campaign_creation_key']];
            $campaignFormOpen = false;
            $campaignEdit = false;
        }
        if (in_array($section, ['dashboard', 'calendar', 'campaigns'], true)) {
            $companyInput = $_GET['company'] ?? 'all';
            if (!is_string($companyInput)
                || ($companyInput !== 'all' && !preg_match('/\A[1-9][0-9]{0,8}\z/', $companyInput))) {
                http_response_code(400);
                echo 'Filter perusahaan tidak valid.';
                exit;
            }
            $monthInput = $_GET['month'] ?? (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->format('Y-m');
            $statusInput = $_GET['status'] ?? 'all';
            $campaignInput = $_GET['campaign'] ?? 'all';
            $detailInput = $_GET['id'] ?? null;
            if (($section === 'calendar' && (!is_string($campaignInput)
                || ($campaignInput !== 'all' && !preg_match('/\A[1-9][0-9]{0,8}\z/', $campaignInput))))
                || ($section === 'campaigns' && (!is_string($statusInput)
                || ($statusInput !== 'all' && !isset(Campaigns::STATUSES[$statusInput]))
                || ($detailInput !== null && (!is_string($detailInput) || !preg_match('/\A[1-9][0-9]{0,8}\z/', $detailInput)))))) {
                http_response_code(400);
                echo 'Filter kampanye tidak valid.';
                exit;
            }
            if ($section === 'calendar' && (!is_string($monthInput)
                || !preg_match('/\A20[0-9]{2}-(0[1-9]|1[0-2])\z/', $monthInput)
                || !is_string($statusInput)
                || ($statusInput !== 'all' && !isset(Dashboard::STATUSES[$statusInput])))) {
                http_response_code(400);
                echo 'Filter bulan atau status tidak valid.';
                exit;
            }
            if ($section === 'calendar' && $method === 'GET' && array_key_exists('date', $_GET)) {
                $dateInput = $_GET['date'];
                if (!is_string($dateInput) || !preg_match('/\A20[0-9]{2}-[0-9]{2}-[0-9]{2}\z/', $dateInput)
                    || substr($dateInput, 0, 7) !== $monthInput
                    || !checkdate((int) substr($dateInput, 5, 2), (int) substr($dateInput, 8, 2), (int) substr($dateInput, 0, 4))) {
                    http_response_code(400);
                    echo 'Tanggal kalender tidak valid.';
                    exit;
                }
                $contentForm['planned_at'] = $dateInput . 'T09:00';
                $contentFormOpen = true;
            }
            try {
                $companyId = $companyInput === 'all' ? null : (int) $companyInput;
                if ($section === 'calendar') {
                    $calendar = (new ContentCalendar($app))->snapshot($companyId, $monthInput, $statusInput,
                        $campaignInput === 'all' ? null : (int) $campaignInput);
                    if ($method === 'GET' && $calendar['selected_campaign'] !== null) {
                        $contentForm['company_id'] = (string) $calendar['selected_campaign']['company_id'];
                        if ($calendar['selected_campaign']['status'] !== 'archived') {
                            $contentForm['campaign_id'] = (string) $calendar['selected_campaign']['id'];
                        }
                    }
                } elseif ($section === 'campaigns') {
                    $campaignData = (new Campaigns($app))->snapshot($companyId, $statusInput,
                        $detailInput === null ? null : (int) $detailInput);
                    $campaignVersion = $campaignData['detail']['version'] ?? null;
                    if ($method === 'GET' && isset($_GET['edit'])) {
                        if ($_GET['edit'] !== '1' || $campaignData['detail'] === null
                            || $campaignData['detail']['status'] === 'archived') {
                            throw new InvalidArgumentException('Invalid campaign edit.');
                        }
                        foreach (array_keys($campaignForm) as $field) {
                            $campaignForm[$field] = (string) $campaignData['detail'][$field];
                        }
                        $campaignEdit = true;
                        $campaignFormOpen = true;
                    }
                } else {
                    $dashboard = (new Dashboard($app))->snapshot($companyId);
                }
            } catch (InvalidArgumentException) {
                // Keep the admin layout: explain the problem and fall back to a valid view instead of a blank page.
                http_response_code(400);
                $editRejected = $section === 'campaigns' && isset($campaignData) && isset($_GET['edit'])
                    && $campaignData['detail'] !== null;
                $filterError = match (true) {
                    $editRejected => 'Kampanye yang sudah diarsipkan tidak dapat diedit.',
                    $section === 'calendar' => 'Kampanye yang dipilih tidak tersedia untuk perusahaan ini. Filter kampanye direset.',
                    $section === 'campaigns' => 'Kampanye tidak ditemukan pada filter ini. Menampilkan daftar kampanye.',
                    default => 'Perusahaan yang dipilih tidak tersedia. Menampilkan semua perusahaan.',
                };
                $fallback = static function (?int $scope) use ($app, $section, $monthInput, $statusInput): array {
                    return match ($section) {
                        'calendar' => (new ContentCalendar($app))->snapshot($scope, $monthInput, $statusInput, null),
                        'campaigns' => (new Campaigns($app))->snapshot($scope, $statusInput, null),
                        default => (new Dashboard($app))->snapshot($scope),
                    };
                };
                if (!$editRejected) {
                    try {
                        $data = $fallback($companyId);
                    } catch (InvalidArgumentException) {
                        $data = $fallback(null);
                    }
                    if ($section === 'calendar') {
                        $calendar = $data;
                    } elseif ($section === 'campaigns') {
                        $campaignData = $data;
                        $campaignVersion = null;
                    } else {
                        $dashboard = $data;
                    }
                }
            }
        }
    }
    $notice = $_SESSION['notice'] ?? null;
    $devResetUrl = $page === 'forgot' && is_string($_SESSION['dev_reset_url'] ?? null) ? $_SESSION['dev_reset_url'] : null;
    unset($_SESSION['notice'], $_SESSION['dev_reset_url']);
    $error = $filterError ?? null;
    $notice ??= $templateNotice ?? null;
    $emailInput = '';
    $resetUsable = false;
    $mailConfigured = Mailer::configured($app);
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');

    if ($page === 'reset' && $method === 'GET' && array_key_exists('token', $_GET)) {
        $token = $_GET['token'];
        unset($_SESSION['reset_token']);
        if (is_string($token) && preg_match('/\A[a-f0-9]{64}\z/', $token)) {
            $_SESSION['reset_token'] = $token;
        }
        // Remove the secret from the address bar before rendering any page or assets.
        redirectTo($app->url('reset'));
    }

    if ($page === 'logout' && $method !== 'POST') {
        header('Allow: POST');
        http_response_code(405);
        echo 'Keluar hanya dapat dilakukan melalui form.';
        exit;
    }
    if ($method === 'POST') {
        if (!$auth->validCsrf($_POST['csrf'] ?? null)) {
            http_response_code(419);
            $error = 'Form telah kedaluwarsa atau tidak valid. Muat ulang halaman dan coba kembali.';
            if ($page === 'logout') {
                $page = 'login';
            }
        } elseif ($page === 'logout') {
            if ($user !== null) {
                $app->audit('logout.succeeded', (int) $user['id']);
            }
            $auth->clearSession();
            $_SESSION['notice'] = 'Anda telah keluar dari akun.';
            redirectTo($app->url());
        } elseif ($page === 'admin' && $section === 'ai') {
            try {
                $action = formField('action');
                $studio = new AiStudio($app);
                if ($action === 'create_ai_brief') {
                    $aiFormOpen = true;
                    foreach (array_keys($aiForm) as $field) {
                        $aiForm[$field] = formField($field);
                    }
                    $aiPlatforms = $_POST['platforms'] ?? [];
                    if (!is_array($aiPlatforms) || !array_is_list($aiPlatforms)
                        || count($aiPlatforms) > count(AiStudio::PLATFORMS)) {
                        $aiPlatforms = [];
                        throw new InvalidArgumentException('Pilihan platform tidak valid.');
                    }
                    foreach ($aiPlatforms as $platform) {
                        if (!is_string($platform) || !isset(AiStudio::PLATFORMS[$platform])) {
                            $aiPlatforms = [];
                            throw new InvalidArgumentException('Pilihan platform tidak valid.');
                        }
                    }
                    if (!hash_equals($_SESSION['ai_creation_key'], $aiForm['creation_key'])) {
                        throw new InvalidArgumentException('Form brief sudah digunakan atau kedaluwarsa. Muat ulang halaman.');
                    }
                    $id = $studio->create($aiForm, $aiPlatforms, (int) $user['id']);
                    $_SESSION['ai_creation_key'] = bin2hex(random_bytes(32));
                    $_SESSION['notice'] = 'Brief tersimpan secara lokal. Belum dikirim ke Gemini.';
                    redirectTo($app->url('admin') . '&section=ai&id=' . $id . '#ai-detail');
                }
                $idInput = formField('draft_id');
                if (!preg_match('/\A[1-9][0-9]{0,8}\z/', $idInput) || $studioData['detail'] === null
                    || (int) $studioData['detail']['id'] !== (int) $idInput) {
                    throw new InvalidArgumentException('Brief pada form tidak sesuai dengan detail halaman.');
                }
                if ($action === 'generate_image') {
                    $imageForm = [];
                    foreach (['platform', 'prompt', 'style', 'aspect_ratio', 'creation_key'] as $field) {
                        $imageForm[$field] = formField('image_' . $field);
                    }
                    if (!hash_equals($_SESSION['ai_image_key'], $imageForm['creation_key'])) {
                        throw new InvalidArgumentException('Form gambar sudah digunakan. Muat ulang detail.');
                    }
                    $imageId = (new AiImages($app))->generate((int) $idInput, (int) $user['id'], $imageForm,
                        formField('image_consent') === '1', new GeminiImage($app));
                    $_SESSION['ai_image_key'] = bin2hex(random_bytes(32));
                    $imageRows = (new AiImages($app))->listing((int) $idInput);
                    foreach ($imageRows as $imageRow) {
                        if ((int) $imageRow['id'] === $imageId && $imageRow['status'] === 'generated') {
                            $_SESSION['notice'] = 'Gambar berhasil disimpan. Preview tersedia di riwayat gambar; belum dipublikasikan.';
                            break;
                        }
                    }
                    redirectTo($app->url('admin') . '&section=ai&id=' . (int) $idInput . '#ai-image-' . $imageId);
                }
                if ($action === 'attach_image') {
                    $imageId = formField('image_id');
                    if (!preg_match('/\A[1-9][0-9]{0,8}\z/', $imageId)) {
                        throw new InvalidArgumentException('ID gambar tidak valid.');
                    }
                    (new AiImages($app))->attach((int) $idInput, (int) $imageId, (int) $user['id'],
                        formField('confirm_image') === '1');
                    $_SESSION['notice'] = 'Gambar dikaitkan ke draft konten, bukan dipublikasikan.';
                    redirectTo($app->url('admin') . '&section=ai&id=' . (int) $idInput . '#ai-image-' . (int) $imageId);
                }
                if ($action === 'save_ai_content') {
                    $contentId = $studio->saveContent((int) $idInput, (int) $user['id'], formField('confirm_draft') === '1');
                    $_SESSION['notice'] = 'Hasil disimpan sebagai Draft AI, belum disetujui atau dipublikasikan.';
                    redirectTo($app->url('admin') . '&section=content&id=' . $contentId);
                }
                $versionInput = formField('version');
                if (!preg_match('/\A[1-9][0-9]{0,8}\z/', $versionInput)) {
                    throw new InvalidArgumentException('Versi brief tidak valid.');
                }
                $studio->queue((int) $idInput, (int) $versionInput, (int) $user['id'], formField('consent') === '1');
                $_SESSION['notice'] = 'Generasi masuk antrean. Worker ai:work harus berjalan; belum ada hasil atau publikasi.';
                redirectTo($app->url('admin') . '&section=ai&id=' . (int) $idInput . '#ai-detail');
            } catch (InvalidArgumentException $validationError) {
                http_response_code(422);
                $error = $validationError->getMessage();
            }
        } elseif ($page === 'admin' && $section === 'content') {
            try {
                $action = formField('action');
                $editor = new ContentEditor($app);
                $targetId = null;
                if ($action !== 'create_content') {
                    $idInput = formField('content_id');
                    if (!preg_match('/\A[1-9][0-9]{0,8}\z/', $idInput)
                        || $contentData['detail'] === null || (int) $contentData['detail']['id'] !== (int) $idInput) {
                        throw new InvalidArgumentException('Konten pada form tidak sesuai dengan halaman detail.');
                    }
                    $targetId = (int) $idInput;
                }
                if ($action === 'submit_review') {
                    (new Approvals($app))->submit($targetId, (int) $user['id'], formField('note'));
                    $_SESSION['notice'] = 'Konten diajukan ke antrean Persetujuan. Belum ada publikasi.';
                    redirectTo($app->url('admin') . '&section=content&id=' . $targetId . '#content-detail');
                }
                if ($action === 'delete_content') {
                    if (formField('confirm_delete') !== '1') {
                        throw new InvalidArgumentException('Konfirmasi penghapusan konten terlebih dahulu.');
                    }
                    $editor->delete($targetId, (int) $user['id']);
                    $_SESSION['notice'] = 'Konten dihapus dari daftar, kalender, dan kampanye. Ide otomatis yang dihapus tidak dibuat ulang.';
                    redirectTo($app->url('admin') . '&' . http_build_query([
                        'section' => 'content', 'company' => $companyInput, 'campaign' => $campaignInput,
                        'status' => $statusInput, 'q' => $searchInput,
                    ]));
                }
                $contentEdit = $action === 'update_content';
                $contentFormOpen = true;
                foreach (array_keys($contentForm) as $field) {
                    $contentForm[$field] = formField($field);
                }
                if ($contentEdit) {
                    $contentVersion = formField('version');
                    if (!preg_match('/\A[1-9][0-9]{0,8}\z/', $contentVersion)) {
                        throw new InvalidArgumentException('Versi konten tidak valid.');
                    }
                    $id = $editor->update($contentForm, (int) $user['id'], $targetId, (int) $contentVersion);
                } else {
                    if (!hash_equals($_SESSION['content_creation_key'], $contentForm['creation_key'])) {
                        throw new InvalidArgumentException('Form konten sudah digunakan atau kedaluwarsa. Muat ulang halaman.');
                    }
                    $id = $editor->create($contentForm, (int) $user['id']);
                    $_SESSION['content_creation_key'] = bin2hex(random_bytes(32));
                    if (preg_match($idPattern, $contentForm['template_id'])) {
                        (new ContentTemplates($app))->markUsed((int) $contentForm['template_id']);
                    }
                }
                $_SESSION['notice'] = 'Konten disimpan. Tanggal rencana tidak memicu publikasi.';
                redirectTo($app->url('admin') . '&section=content&id=' . $id);
            } catch (InvalidArgumentException $validationError) {
                http_response_code(422);
                $error = $validationError->getMessage();
            }
        } elseif ($page === 'admin' && $section === 'templates') {
            try {
                $action = formField('action');
                $templateInput = formField('template_id');
                if ($templateInput !== '' && !preg_match($idPattern, $templateInput)) {
                    throw new InvalidArgumentException('ID template tidak valid.');
                }
                if ($action === 'save_template') {
                    $templateFormOpen = true;
                    foreach (array_keys($templateForm) as $field) {
                        $templateForm[$field] = formField($field);
                    }
                    if ($templateInput === '') {
                        if (!hash_equals($_SESSION['template_creation_key'], $templateForm['creation_key'])) {
                            throw new InvalidArgumentException('Form template sudah digunakan atau kedaluwarsa. Muat ulang halaman.');
                        }
                        $templateService->save($templateForm, (int) $user['id']);
                        $_SESSION['template_creation_key'] = bin2hex(random_bytes(32));
                        $_SESSION['notice'] = 'Template baru disimpan dan siap digunakan dari menu Ide & draft.';
                    } else {
                        $templateEdit = $templateService->find((int) $templateInput);
                        $versionInput = formField('version');
                        if ($templateEdit === null || !preg_match($idPattern, $versionInput)) {
                            throw new InvalidArgumentException('Template atau versinya tidak valid.');
                        }
                        $templateService->save($templateForm, (int) $user['id'], (int) $templateInput, (int) $versionInput);
                        $_SESSION['notice'] = 'Perubahan template disimpan.';
                    }
                } else {
                    $versionInput = formField('version');
                    if ($templateInput === '' || !preg_match($idPattern, $versionInput)) {
                        throw new InvalidArgumentException('Template atau versinya tidak valid.');
                    }
                    $archive = $action === 'archive_template';
                    $templateService->setStatus((int) $templateInput, (int) $versionInput, $archive ? 'archived' : 'active', (int) $user['id']);
                    $_SESSION['notice'] = $archive ? 'Template diarsipkan. Konten yang pernah memakainya tidak berubah.' : 'Template diaktifkan kembali.';
                }
                redirectTo($app->url('admin') . '&' . http_build_query(['section' => 'templates',
                    'company' => $selectedCompany['id'] ?? 'all', 'status' => $templateStatus, 'q' => $templateSearch]));
            } catch (InvalidArgumentException $validationError) {
                http_response_code(422);
                $error = $validationError->getMessage();
            }
        } elseif ($page === 'admin' && $section === 'approvals') {
            try {
                $contentInput = formField('content_id');
                if (!preg_match($idPattern, $contentInput)) {
                    throw new InvalidArgumentException('Pilih konten yang valid.');
                }
                $decision = formField('action') === 'approve_content' ? 'approve' : 'revise';
                (new Approvals($app))->decide((int) $contentInput, (int) $user['id'], $decision, formField('note'));
                $_SESSION['notice'] = $decision === 'approve'
                    ? 'Konten disetujui. Persetujuan tidak memicu publikasi otomatis.'
                    : 'Konten dikembalikan untuk revisi beserta catatan Anda.';
                redirectTo($app->url('admin') . '&' . http_build_query(['section' => 'approvals',
                    'company' => $selectedCompany['id'] ?? 'all', 'tab' => $approvalTab]));
            } catch (InvalidArgumentException $validationError) {
                http_response_code(422);
                $error = $validationError->getMessage();
                $approvalData = (new Approvals($app))->queue($companyScope, $approvalTab);
            }
        } elseif ($page === 'admin' && in_array($section, ['queue', 'publications', 'accounts', 'companies', 'brands', 'users', 'settings'], true)) {
            try {
                $action = formField('action');
                $actor = (int) $user['id'];
                $back = $_SERVER['REQUEST_URI'] ?? $app->url('admin') . '&section=' . $section;
                if (in_array($section, ['queue', 'publications'], true)) {
                    $contentId = Input::id(formField('content_id'), 'Pilih konten yang valid.');
                    $publishing = new Publishing($app);
                    $_SESSION['notice'] = match ($action) {
                        'schedule_content' => (function () use ($publishing, $contentId, $actor): string {
                            $publishing->schedule($contentId, formField('scheduled_at'), formField('account_id'), $actor);
                            return 'Konten dijadwalkan. Postora belum memposting otomatis; posting sesuai jadwal lalu tandai terbit.';
                        })(),
                        'unschedule_content' => (function () use ($publishing, $contentId, $actor): string {
                            $publishing->unschedule($contentId, $actor);
                            return 'Jadwal dibatalkan. Konten kembali ke daftar siap dijadwalkan.';
                        })(),
                        'mark_published' => (function () use ($publishing, $contentId, $actor): string {
                            $publishing->markPublished($contentId, formField('url'), formField('note'), $actor);
                            return 'Konten ditandai terbit dan tercatat di riwayat publikasi.';
                        })(),
                        'mark_failed' => (function () use ($publishing, $contentId, $actor): string {
                            $publishing->markFailed($contentId, formField('note'), $actor);
                            return 'Konten ditandai gagal. Lihat menu Riwayat & kegagalan untuk menindaklanjuti.';
                        })(),
                        'retry_content' => (function () use ($publishing, $contentId, $actor): string {
                            $publishing->retry($contentId, $actor);
                            return 'Konten dikembalikan ke antrean dan siap dijadwalkan ulang.';
                        })(),
                        default => (function () use ($publishing, $contentId, $actor): string {
                            $publishing->cancel($contentId, formField('note'), $actor);
                            return 'Publikasi dibatalkan. Konten tetap tersimpan dengan status Dibatalkan.';
                        })(),
                    };
                    redirectTo($back);
                }
                if ($section === 'accounts') {
                    if ($action === 'delete_account') {
                        $accountService->remove(Input::id(formField('account_ref'), 'Akun tidak valid.'), $actor);
                        $_SESSION['notice'] = 'Akun kanal dihapus.';
                    } else {
                        $accountFormOpen = true;
                        foreach (array_keys($accountForm) as $field) {
                            $accountForm[$field] = formField($field);
                        }
                        $reference = formField('account_ref');
                        $accountService->save($accountForm, $actor, $reference === '' ? null : Input::id($reference, 'Akun tidak valid.'));
                        $_SESSION['notice'] = $reference === '' ? 'Akun kanal ditambahkan.' : 'Akun kanal diperbarui.';
                    }
                    redirectTo($app->url('admin') . '&' . http_build_query(['section' => 'accounts', 'company' => $selectedCompany['id'] ?? 'all']));
                }
                if ($section === 'companies') {
                    if ($action === 'save_company') {
                        $companyFormOpen = true;
                        $companyForm = ['name' => formField('name'), 'timezone' => formField('timezone')];
                        $reference = formField('company_ref');
                        $companyService->save($companyForm['name'], $companyForm['timezone'], $actor, $reference === '' ? null : Input::id($reference, 'Perusahaan tidak valid.'));
                        $_SESSION['notice'] = $reference === '' ? 'Perusahaan ditambahkan dan langsung aktif.' : 'Data perusahaan diperbarui.';
                    } else {
                        $active = $action === 'activate_company';
                        $companyService->setStatus(Input::id(formField('company_ref'), 'Perusahaan tidak valid.'), $active ? 'active' : 'inactive', $actor);
                        $_SESSION['notice'] = $active ? 'Perusahaan diaktifkan kembali.' : 'Perusahaan dinonaktifkan. Data tetap tersimpan, tetapi tidak dapat menerima konten baru.';
                    }
                    redirectTo($app->url('admin') . '&section=companies');
                }
                if ($section === 'brands') {
                    if ($brandCompany === null || Input::id(formField('company_id'), 'Perusahaan tidak valid.') !== (int) $brandCompany['id']) {
                        throw new InvalidArgumentException('Perusahaan pada form tidak sesuai dengan halaman.');
                    }
                    foreach (array_keys($brandForm) as $field) {
                        $brandForm[$field] = formField($field);
                    }
                    $versionInput = formField('version');
                    if (!preg_match('/\A[0-9]{1,9}\z/', $versionInput)) {
                        throw new InvalidArgumentException('Versi profil tidak valid.');
                    }
                    (new BrandProfiles($app))->save((int) $brandCompany['id'], $brandForm, (int) $versionInput, $actor);
                    $_SESSION['notice'] = 'Profil merek disimpan. Studio AI memakai audiens dan gaya bahasa ini sebagai isian awal.';
                    redirectTo($app->url('admin') . '&section=brands&company=' . (int) $brandCompany['id']);
                }
                if ($section === 'users') {
                    if ($action === 'create_user') {
                        $userFormOpen = true;
                        $userForm = ['name' => formField('name'), 'email' => formField('email')];
                        $email = $userService->create($userForm['name'], $userForm['email'], $actor);
                        $result = $auth->requestReset($email, $ip);
                        $_SESSION['notice'] = $result === 'accepted'
                            ? 'Admin ditambahkan. Tautan untuk membuat kata sandi dikirim ke ' . $email . '.'
                            : 'Admin ditambahkan, tetapi email belum dapat dikirim. Atur kata sandi lewat console: php bin/console.php admin:password ' . $email;
                        if ($auth->developmentResetUrl() !== null) {
                            $_SESSION['user_reset_link'] = $auth->developmentResetUrl();
                        }
                    } else {
                        $target = $userService->find(Input::id(formField('user_ref'), 'Pengguna tidak valid.'));
                        if ($action === 'send_reset') {
                            if (!(int) $target['is_active']) {
                                throw new InvalidArgumentException('Aktifkan pengguna terlebih dahulu sebelum mengirim tautan.');
                            }
                            $result = $auth->requestReset($target['email'], $ip);
                            if ($result !== 'accepted') {
                                throw new InvalidArgumentException($result === 'rate_limited' ? 'Terlalu banyak permintaan. Coba lagi 15 menit lagi.' : 'Layanan email belum dikonfigurasi.');
                            }
                            $app->audit('user.reset_sent', $actor);
                            $_SESSION['notice'] = 'Tautan atur ulang kata sandi dikirim ke ' . $target['email'] . '.';
                            if ($auth->developmentResetUrl() !== null) {
                                $_SESSION['user_reset_link'] = $auth->developmentResetUrl();
                            }
                        } elseif ($action === 'rename_user') {
                            $userService->rename((int) $target['id'], formField('name'), $actor);
                            $_SESSION['notice'] = 'Nama pengguna diperbarui.';
                        } else {
                            $active = $action === 'activate_user';
                            $userService->setActive((int) $target['id'], $active, $actor);
                            $_SESSION['notice'] = $active ? 'Pengguna diaktifkan kembali.' : 'Pengguna dinonaktifkan dan seluruh sesinya diakhiri.';
                        }
                    }
                    redirectTo($app->url('admin') . '&section=users');
                }
                // settings: change own password
                $newVersion = (new UserDirectory($app))->changePassword($actor, formField('current_password'), formField('new_password'), formField('confirm_password'));
                session_regenerate_id(true);
                $_SESSION['auth_version'] = $newVersion;
                $_SESSION['notice'] = 'Kata sandi diganti. Sesi di perangkat lain otomatis diakhiri.';
                redirectTo($app->url('admin') . '&section=settings');
            } catch (InvalidArgumentException $validationError) {
                http_response_code(422);
                $error = $validationError->getMessage();
                if (isset($queueData)) {
                    $queueData = (new Publishing($app))->queue($companyScope);
                }
            }
        } elseif ($page === 'admin' && $section === 'campaigns') {
            $action = formField('action');
            $campaignService = new Campaigns($app);
            try {
                $targetId = null;
                if ($action !== 'create_campaign') {
                    $idInput = formField('campaign_id');
                    if (!preg_match('/\A[1-9][0-9]{0,8}\z/', $idInput)) {
                        throw new InvalidArgumentException('ID kampanye tidak valid.');
                    }
                    $targetId = (int) $idInput;
                    if ($campaignData['detail'] === null || (int) $campaignData['detail']['id'] !== $targetId) {
                        throw new InvalidArgumentException('Kampanye pada form tidak sesuai dengan halaman detail.');
                    }
                }
                if (in_array($action, ['create_campaign', 'update_campaign'], true)) {
                    $campaignEdit = $action === 'update_campaign';
                    $campaignFormOpen = true;
                    foreach (array_keys($campaignForm) as $field) {
                        $campaignForm[$field] = formField($field);
                    }
                    if (!$campaignEdit && !hash_equals($_SESSION['campaign_creation_key'], $campaignForm['creation_key'])) {
                        throw new InvalidArgumentException('Form kampanye sudah digunakan atau kedaluwarsa. Muat ulang halaman.');
                    }
                    $versionInput = formField('version');
                    $campaignVersion = $versionInput;
                    if ($campaignEdit && !preg_match('/\A[1-9][0-9]*\z/', $versionInput)) {
                        throw new InvalidArgumentException('Versi kampanye tidak valid.');
                    }
                    $targetId = $campaignService->save($campaignForm, (int) $user['id'], $targetId,
                        $campaignEdit ? (int) $versionInput : null);
                    if (!$campaignEdit) {
                        $_SESSION['campaign_creation_key'] = bin2hex(random_bytes(32));
                    }
                    $_SESSION['notice'] = 'Kampanye berhasil disimpan. Tidak ada publikasi otomatis.';
                } elseif ($action === 'archive_campaign') {
                    $versionInput = formField('version');
                    if (formField('confirm_archive') !== '1' || !preg_match('/\A[1-9][0-9]*\z/', $versionInput)) {
                        throw new InvalidArgumentException('Centang konfirmasi arsip dan gunakan versi form yang valid.');
                    }
                    $campaignService->archive($targetId, (int) $versionInput, (int) $user['id']);
                    $_SESSION['notice'] = 'Kampanye diarsipkan. Konten dan riwayatnya tetap disimpan.';
                } else {
                    $contentInput = formField('content_id');
                    if (!preg_match('/\A[1-9][0-9]{0,8}\z/', $contentInput)) {
                        throw new InvalidArgumentException('Pilih konten yang valid.');
                    }
                    $campaignService->assign($targetId, (int) $contentInput, (int) $user['id']);
                    $_SESSION['notice'] = 'Konten berhasil dikaitkan ke kampanye.';
                }
                redirectTo($app->url('admin') . '&section=campaigns&id=' . $targetId);
            } catch (InvalidArgumentException $validationError) {
                http_response_code(422);
                $error = $validationError->getMessage();
            }
        } elseif ($page === 'admin' && $section === 'calendar') {
            $action = formField('action');
            try {
                if ($action === 'delete_content') {
                    $contentId = formField('content_id');
                    if (!preg_match('/\A[1-9][0-9]{0,8}\z/', $contentId) || formField('confirm_delete') !== '1') {
                        throw new InvalidArgumentException('Konfirmasi penghapusan dan pilih konten yang valid.');
                    }
                    (new ContentEditor($app))->delete((int) $contentId, (int) $user['id']);
                    $_SESSION['notice'] = 'Konten dihapus dari kalender dan dashboard. Ide otomatis yang dihapus tidak akan dibuat ulang.';
                    redirectTo($app->url('admin') . '&' . http_build_query([
                        'section' => 'calendar', 'company' => $companyInput, 'month' => $monthInput, 'status' => $statusInput, 'campaign' => $campaignInput,
                    ]));
                }
                if ($action === 'create_content') {
                    foreach (array_keys($contentForm) as $field) {
                        $contentForm[$field] = formField($field);
                    }
                    $contentFormOpen = true;
                    if (!hash_equals($_SESSION['content_creation_key'], $contentForm['creation_key'])) {
                        throw new InvalidArgumentException('Form konten sudah digunakan atau kedaluwarsa. Muat ulang halaman.');
                    }
                    (new ContentEditor($app))->create($contentForm, (int) $user['id']);
                    $_SESSION['content_creation_key'] = bin2hex(random_bytes(32));
                    $_SESSION['notice'] = 'Konten disimpan sebagai ' . ContentEditor::INITIAL_STATUSES[$contentForm['status']]
                        . '. Tanggal rencana bukan jadwal publikasi otomatis.';
                    redirectTo($app->url('admin') . '&' . http_build_query([
                        'section' => 'calendar', 'company' => $contentForm['company_id'],
                        'month' => $contentForm['planned_at'] === '' ? $monthInput : substr($contentForm['planned_at'], 0, 7),
                        'campaign' => $contentForm['campaign_id'] === '' ? 'all' : $contentForm['campaign_id'],
                    ]));
                }
                $automation = new ObservanceAutomation($app);
                if ($action === 'automation_disable') {
                    $automation->disable((int) $user['id']);
                    $_SESSION['notice'] = 'Pembuatan ide otomatis dijeda. Konten yang sudah ada tidak dihapus.';
                } else {
                    if ($action === 'automation_enable') {
                        $automation->enable((int) $user['id']);
                    }
                    $summary = $automation->generate((int) substr($monthInput, 0, 4));
                    if (!$summary['enabled']) {
                        throw new InvalidArgumentException('Aktifkan ide otomatis terlebih dahulu.');
                    }
                    $_SESSION['notice'] = $summary['created'] . ' ide baru dibuat untuk semua perusahaan aktif pada tahun '
                        . $summary['year'] . '. Ide yang sudah ada tidak ditimpa; tidak ada publikasi.';
                }
                redirectTo($app->url('admin') . '&' . http_build_query([
                    'section' => 'calendar', 'company' => $companyInput, 'month' => $monthInput, 'status' => $statusInput, 'campaign' => $campaignInput,
                ]));
            } catch (InvalidArgumentException $validationError) {
                http_response_code(422);
                $error = $validationError->getMessage();
            }
        } elseif ($page === 'login' && $user === null) {
            $emailInput = trim(formField('email'));
            $email = emailAddress($emailInput);
            $password = formField('password');
            if ($email === null || $password === '') {
                http_response_code(422);
                $error = 'Masukkan email yang valid dan kata sandi Anda.';
            } else {
                $result = $auth->login($email, $password, $ip);
                if ($result === 'ok') {
                    redirectTo($app->url('admin'));
                }
                http_response_code($result === 'rate_limited' ? 429 : 422);
                if ($result === 'rate_limited') {
                    header('Retry-After: 900');
                }
                $error = $result === 'rate_limited'
                    ? 'Terlalu banyak percobaan masuk. Tunggu 15 menit sebelum mencoba kembali.'
                    : 'Email atau kata sandi tidak cocok. Periksa kembali dan coba lagi.';
            }
        } elseif ($page === 'forgot') {
            $emailInput = trim(formField('email'));
            $email = emailAddress($emailInput);
            if ($email === null) {
                http_response_code(422);
                $error = 'Masukkan alamat email yang valid.';
            } else {
                $result = $auth->requestReset($email, $ip);
                if ($result === 'accepted') {
                    $_SESSION['notice'] = 'Jika email terdaftar dan akun aktif, permintaan tautan reset akan diproses. Periksa kotak masuk dan folder spam.';
                    if ($auth->developmentResetUrl() !== null) {
                        $_SESSION['dev_reset_url'] = $auth->developmentResetUrl();
                    }
                    redirectTo($app->url('forgot'));
                }
                http_response_code($result === 'rate_limited' ? 429 : 503);
                if ($result === 'rate_limited') {
                    header('Retry-After: 900');
                }
                $error = $result === 'rate_limited'
                    ? 'Terlalu banyak permintaan. Tunggu 15 menit sebelum mencoba kembali.'
                    : 'Layanan email reset belum tersedia. Hubungi administrator.';
            }
        } elseif ($page === 'reset') {
            if (!$app->rateLimit('reset-submit-ip:' . $ip, 20, 900)) {
                http_response_code(429);
                header('Retry-After: 900');
                $error = 'Terlalu banyak percobaan. Tunggu 15 menit sebelum mencoba kembali.';
            } else {
                $token = $_SESSION['reset_token'] ?? '';
                $password = formField('password');
                $confirmation = formField('confirmation');
                if (!$auth->resetUsable($token)) {
                    http_response_code(422);
                    $error = 'Tautan reset tidak valid, sudah digunakan, atau telah kedaluwarsa.';
                } elseif (($problem = passwordProblem($password)) !== null) {
                    http_response_code(422);
                    $error = $problem;
                } elseif (!hash_equals($password, $confirmation)) {
                    http_response_code(422);
                    $error = 'Konfirmasi kata sandi belum cocok.';
                } elseif ($auth->resetPassword($token, $password)) {
                    $auth->clearSession();
                    $_SESSION['notice'] = 'Kata sandi berhasil diperbarui. Masuk kembali dengan kata sandi baru; semua session lama telah dicabut.';
                    redirectTo($app->url());
                } else {
                    http_response_code(422);
                    $error = 'Tautan reset tidak valid, sudah digunakan, atau telah kedaluwarsa.';
                }
            }
        }
    }
    if ($page === 'reset') {
        $resetUsable = $auth->resetUsable($_SESSION['reset_token'] ?? '');
        if (!$resetUsable) {
            unset($_SESSION['reset_token']);
        }
    }
    $csrf = $auth->csrf();
    if ($page === 'admin' || ($page === 'login' && $user !== null)) {
        $navigation = adminNavigation();
        $sections = array_merge(...array_values($navigation));
        $section = $section ?? 'dashboard';
        if ($section === 'dashboard' && !isset($dashboard)) {
            $dashboard = (new Dashboard($app))->snapshot(null);
        }
        require dirname(__DIR__) . '/templates/admin.php';
    } else {
        require dirname(__DIR__) . '/templates/auth.php';
    }
} catch (InvalidArgumentException $error) {
    http_response_code(400);
    echo 'Form tidak valid. Muat ulang halaman dan coba kembali.';
} catch (Throwable $error) {
    $reference = bin2hex(random_bytes(8));
    error_log('Web failure: ' . get_class($error) . '; reference=' . $reference);
    if (isset($app)) {
        $app->log('web.failed', $reference);
    }
    http_response_code(503);
    echo '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>Layanan belum tersedia</title><h1>Layanan belum tersedia</h1>'
        . '<p>Silakan hubungi administrator dan sertakan kode referensi: ' . escape($reference) . '.</p></html>';
}
