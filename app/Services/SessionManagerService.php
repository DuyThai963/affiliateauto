<?php

namespace App\Services;

use App\Models\Channel;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Process\Process;
use ZipArchive;

class SessionManagerService
{
    /**
     * Các thư mục/file rác nặng nề của Chromium cần loại bỏ khi đóng gói Session ZIP.
     *
     * @var array<int, string>
     */
    protected array $excludedProfilePaths = [
        'Cache',
        'Code Cache',
        'GPUCache',
        'GrShaderCache',
        'ShaderCache',
        'DawnCache',
        'DawnGraphiteCache',
        'DawnWebGPUCache',
        'Crashpad',
        'BrowserMetrics',
        'Safe Browsing',
        'WidevineCdm',
        'OptimizationGuidePredictionModels',
        'ComponentUpdate',
        'Service Worker/CacheStorage',
        'Service Worker/ScriptCache',
        'SingletonLock',
        'SingletonSocket',
        'SingletonCookie',
        'lockfile',
    ];

    /**
     * Xác định đường dẫn binary Node.js >= 20 để chạy Playwright ổn định trên cả Windows Laragon và Linux.
     */
    public function resolveNodeBinary(): string
    {
        $configuredNode = env('NODE_BIN');
        if (!empty($configuredNode) && File::exists((string) $configuredNode)) {
            return (string) $configuredNode;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $candidates = [
                'D:\\laragon\\laragon\\bin\\nodejs\\node-v22\\node.exe',
                'D:\\laragon\\laragon\\bin\\nodejs\\node-v20\\node.exe',
                'C:\\Program Files\\nodejs\\node.exe',
            ];

            $laragonNodeBase = 'D:\\laragon\\laragon\\bin\\nodejs';
            if (File::isDirectory($laragonNodeBase)) {
                $dirs = glob($laragonNodeBase . '\\node-v2*', GLOB_ONLYDIR) ?: [];
                rsort($dirs);
                foreach ($dirs as $dir) {
                    array_unshift($candidates, $dir . '\\node.exe');
                }
            }

            foreach (array_unique($candidates) as $candidatePath) {
                if (File::exists($candidatePath)) {
                    return $candidatePath;
                }
            }
        }

        return 'node';
    }

    /**
     * Khởi tạo Symfony Process chạy Node.js, đảm bảo khôi phục các biến môi trường hệ thống Windows
     * (khắc phục lỗi ncrypto::CSPRNG và mất đường dẫn ms-playwright khi chạy dưới php artisan serve).
     *
     * @param array<int, string> $scriptAndArgs
     */
    public function buildNodeProcess(array $scriptAndArgs, int $timeout = 60): Process
    {
        $nodeBinary = $this->resolveNodeBinary();
        $command = array_merge([$nodeBinary], $scriptAndArgs);

        $envOverrides = null;
        if (PHP_OS_FAMILY === 'Windows') {
            $winDir = getenv('SystemRoot') ?: getenv('SYSTEMROOT') ?: getenv('WINDIR') ?: 'C:\\Windows';
            $currentUser = get_current_user() ?: 'Admin';
            $defaultProfile = 'C:\\Users\\' . $currentUser;
            $userProfile = getenv('USERPROFILE') ?: (File::isDirectory($defaultProfile) ? $defaultProfile : null);
            $localAppData = getenv('LOCALAPPDATA') ?: ($userProfile ? $userProfile . '\\AppData\\Local' : null);
            $appData = getenv('APPDATA') ?: ($userProfile ? $userProfile . '\\AppData\\Roaming' : null);
            $tempDir = getenv('TEMP') ?: ($localAppData ? $localAppData . '\\Temp' : $winDir . '\\Temp');

            $envOverrides = array_filter([
                'SystemRoot' => $winDir,
                'SYSTEMROOT' => $winDir,
                'WINDIR' => $winDir,
                'COMSPEC' => getenv('COMSPEC') ?: $winDir . '\\system32\\cmd.exe',
                'USERPROFILE' => $userProfile,
                'LOCALAPPDATA' => $localAppData,
                'APPDATA' => $appData,
                'TEMP' => $tempDir,
                'TMP' => $tempDir,
                'ProgramData' => getenv('ProgramData') ?: 'C:\\ProgramData',
                'PATH' => getenv('PATH') ?: null,
            ], function ($value) {
                return !empty($value);
            });
        }

        $process = new Process($command, base_path(), $envOverrides);
        $process->setTimeout($timeout);

        return $process;
    }

    /**
     * Khởi chạy cửa sổ trình duyệt Playwright để người dùng đăng nhập thủ công.
     */
    public function launchBrowserLoginProcess(Channel $channel): void
    {
        $platform = strtolower($channel->platform);
        $absoluteProfilePath = $this->resolveProfilePath($channel);

        if (!File::exists($absoluteProfilePath)) {
            File::makeDirectory($absoluteProfilePath, 0755, true);
        }

        if (app()->runningUnitTests()) {
            return;
        }

        $nodeBinary = $this->resolveNodeBinary();
        $scriptPath = base_path('scripts' . DIRECTORY_SEPARATOR . 'open_browser_login.js');

        if (PHP_OS_FAMILY === 'Windows') {
            $command = sprintf(
                'start "AffiliateAuto Login" cmd /c "call "%s" "%s" --platform %s --profile-path "%s" || pause"',
                $nodeBinary,
                $scriptPath,
                $platform,
                $absoluteProfilePath
            );
            exec($command);
            return;
        }

        $process = new Process([
            $nodeBinary,
            $scriptPath,
            '--platform',
            $platform,
            '--profile-path',
            $absoluteProfilePath,
        ]);
        $process->start();
    }

    /**
     * Xác định đường dẫn tuyệt đối của thư mục Browser Profile của kênh.
     */
    public function resolveProfilePath(Channel $channel): string
    {
        $rawPath = $channel->browser_profile_path;

        if (empty($rawPath)) {
            $platform = strtolower($channel->platform);
            $rawPath = 'storage/app/browser_profiles/' . $platform . '_' . $channel->id;
            $channel->update(['browser_profile_path' => $rawPath]);
        }

        if (str_starts_with($rawPath, 'storage/')) {
            return base_path($rawPath);
        }

        if (File::isAbsolutePath($rawPath)) {
            return $rawPath;
        }

        return storage_path('app/' . ltrim($rawPath, '/\\'));
    }

    /**
     * Đường dẫn tới file session_state.json (Playwright storageState) trong profile.
     */
    public function getSessionStateFilePath(Channel $channel): string
    {
        return $this->resolveProfilePath($channel) . DIRECTORY_SEPARATOR . 'session_state.json';
    }

    /**
     * Lưu chuỗi JSON storageState (cookies + localStorage) vào Database Neon và ghi ra file đĩa.
     *
     * @return array{success: bool, message: string, cookie_count: int}
     */
    public function saveSessionStateJson(Channel $channel, string $jsonContent): array
    {
        $trimmedContent = trim($jsonContent);
        if (empty($trimmedContent)) {
            return [
                'success' => false,
                'message' => 'Nội dung Session JSON đang trống.',
                'cookie_count' => 0,
            ];
        }

        $decodedState = json_decode($trimmedContent, true);
        $normalizedState = $this->normalizeStorageState($decodedState);

        if ($normalizedState === null) {
            return [
                'success' => false,
                'message' => 'Định dạng Session JSON không hợp lệ. Hỗ trợ Playwright storageState ({"cookies":[...]}) hoặc mảng JSON từ Cookie-Editor.',
                'cookie_count' => 0,
            ];
        }

        $cookieCount = count($normalizedState['cookies']);
        $normalizedJson = json_encode($normalizedState, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        // Ghi ra file session_state.json trong thư mục profile
        $profileDir = $this->resolveProfilePath($channel);
        if (!File::exists($profileDir)) {
            File::makeDirectory($profileDir, 0755, true);
        }
        File::put($this->getSessionStateFilePath($channel), $normalizedJson);

        // Lưu vĩnh viễn vào DB để không bị mất khi redeploy container Production
        $channel->update([
            'session_state' => $normalizedJson,
            'session_updated_at' => now(),
            'status' => 'active',
            'health_notes' => "Đã lưu Session JSON ({$cookieCount} cookies) vào DB.",
            'last_healthchecked_at' => now(),
        ]);

        Log::info("SessionManagerService: Đã lưu Session JSON ({$cookieCount} cookies) vào DB cho kênh #{$channel->id}.");

        return [
            'success' => true,
            'message' => "Đã nạp thành công Session JSON ({$cookieCount} cookies) và lưu vào Database!",
            'cookie_count' => $cookieCount,
        ];
    }

    /**
     * Chuẩn hóa dữ liệu JSON từ Playwright storageState hoặc mảng Cookies xuất từ Cookie-Editor.
     *
     * @return array{cookies: array<int, array<string, mixed>>, origins: array<int, mixed>}|null
     */
    protected function normalizeStorageState(mixed $decodedState): ?array
    {
        if (!is_array($decodedState) || empty($decodedState)) {
            return null;
        }

        $rawCookies = null;
        $origins = [];

        if (isset($decodedState['cookies']) && is_array($decodedState['cookies'])) {
            $rawCookies = $decodedState['cookies'];
            $origins = is_array($decodedState['origins'] ?? null) ? $decodedState['origins'] : [];
        } elseif (array_is_list($decodedState) && isset($decodedState[0]['name'], $decodedState[0]['value'])) {
            $rawCookies = $decodedState;
        }

        if ($rawCookies === null || empty($rawCookies)) {
            return null;
        }

        $normalizedCookies = [];
        foreach ($rawCookies as $cookie) {
            if (!is_array($cookie) || empty($cookie['name']) || !isset($cookie['value'])) {
                continue;
            }

            $rawSameSite = strtolower((string) ($cookie['sameSite'] ?? 'lax'));
            $sameSite = match ($rawSameSite) {
                'no_restriction', 'none' => 'None',
                'strict' => 'Strict',
                default => 'Lax',
            };

            $secure = (bool) ($cookie['secure'] ?? ($sameSite === 'None'));
            if ($sameSite === 'None') {
                $secure = true;
            }

            $expires = -1;
            if (isset($cookie['expires']) && is_numeric($cookie['expires'])) {
                $expires = (float) $cookie['expires'];
            } elseif (isset($cookie['expirationDate']) && is_numeric($cookie['expirationDate'])) {
                $expires = (float) $cookie['expirationDate'];
            }

            $normalizedCookies[] = [
                'name' => (string) $cookie['name'],
                'value' => (string) $cookie['value'],
                'domain' => (string) ($cookie['domain'] ?? '.tiktok.com'),
                'path' => (string) ($cookie['path'] ?? '/'),
                'expires' => $expires,
                'httpOnly' => (bool) ($cookie['httpOnly'] ?? false),
                'secure' => $secure,
                'sameSite' => $sameSite,
            ];
        }

        if (empty($normalizedCookies)) {
            return null;
        }

        return [
            'cookies' => $normalizedCookies,
            'origins' => $origins,
        ];
    }

    /**
     * Đồng bộ file session_state.json trên đĩa (sau khi Login GUI / Healthcheck) vào Database.
     */
    public function syncSessionStateFromDisk(Channel $channel): bool
    {
        $stateFilePath = $this->getSessionStateFilePath($channel);

        if (!File::exists($stateFilePath)) {
            return false;
        }

        $jsonContent = File::get($stateFilePath);
        $result = $this->saveSessionStateJson($channel, $jsonContent);

        return $result['success'];
    }

    /**
     * Khôi phục file session_state.json từ Database xuống đĩa trước khi chạy Playwright trên server mới.
     */
    public function ensureStorageStateOnDisk(Channel $channel): ?string
    {
        $stateFilePath = $this->getSessionStateFilePath($channel);

        if (!empty($channel->session_state)) {
            $profileDir = dirname($stateFilePath);
            if (!File::exists($profileDir)) {
                File::makeDirectory($profileDir, 0755, true);
            }

            File::put($stateFilePath, $channel->session_state);
            return $stateFilePath;
        }

        return File::exists($stateFilePath) ? $stateFilePath : null;
    }

    /**
     * Xuất chuỗi JSON Session từ DB hoặc từ file trên đĩa (dùng để copy/in/tải về gắn Production).
     */
    public function exportSessionStateJson(Channel $channel): ?string
    {
        if (!empty($channel->session_state)) {
            return $channel->session_state;
        }

        $stateFilePath = $this->getSessionStateFilePath($channel);
        if (File::exists($stateFilePath)) {
            $content = File::get($stateFilePath);
            $this->syncSessionStateFromDisk($channel);
            return $content;
        }

        return null;
    }

    /**
     * Trả về metadata tóm tắt tình trạng Session của kênh cho giao diện.
     *
     * @return array{has_db_state: bool, cookie_count: int, updated_at: ?string, has_disk_profile: bool}
     */
    public function getSessionMetadata(Channel $channel): array
    {
        $cookieCount = 0;
        $hasDbState = !empty($channel->session_state);

        if ($hasDbState) {
            $decoded = json_decode($channel->session_state, true);
            if (is_array($decoded) && isset($decoded['cookies']) && is_array($decoded['cookies'])) {
                $cookieCount = count($decoded['cookies']);
            }
        }

        $profileDir = $this->resolveProfilePath($channel);
        $hasDiskProfile = File::exists($profileDir) && count(File::files($profileDir)) > 0;

        if (!$hasDiskProfile && File::exists($profileDir)) {
            $hasDiskProfile = count(File::allFiles($profileDir)) > 0;
        }

        return [
            'has_db_state' => $hasDbState,
            'cookie_count' => $cookieCount,
            'updated_at' => $channel->session_updated_at ? $channel->session_updated_at->format('H:i:s d/m/Y') : null,
            'has_disk_profile' => $hasDiskProfile,
        ];
    }

    /**
     * Nén thư mục profile Playwright (đã lọc bỏ thư mục Cache nặng) thành file zip gọn nhẹ.
     */
    public function exportSessionZip(Channel $channel): ?string
    {
        $profileDir = $this->resolveProfilePath($channel);

        // Nếu trên đĩa chưa có nhưng trong DB có session_state -> khôi phục ra đĩa trước
        if (!File::exists($profileDir) && !empty($channel->session_state)) {
            $this->ensureStorageStateOnDisk($channel);
        }

        if (!File::exists($profileDir) || !File::isDirectory($profileDir)) {
            Log::warning("SessionManagerService: Thư mục profile của kênh #{$channel->id} không tồn tại ({$profileDir})");
            return null;
        }

        $files = File::allFiles($profileDir);
        if (count($files) === 0) {
            Log::warning("SessionManagerService: Thư mục profile của kênh #{$channel->id} đang rỗng");
            return null;
        }

        $tempDir = storage_path('app/temp_assets');
        if (!File::exists($tempDir)) {
            File::makeDirectory($tempDir, 0755, true);
        }

        $platform = strtolower($channel->platform);
        $zipFileName = "session_{$platform}_{$channel->id}_" . time() . ".zip";
        $zipFilePath = $tempDir . DIRECTORY_SEPARATOR . $zipFileName;

        $zip = new ZipArchive();
        $openResult = $zip->open($zipFilePath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        if ($openResult !== true) {
            Log::error("SessionManagerService: Không thể khởi tạo file zip tại {$zipFilePath}, mã lỗi: {$openResult}");
            return null;
        }

        $realProfileDir = rtrim(realpath($profileDir) ?: $profileDir, DIRECTORY_SEPARATOR);
        $directoryIterator = new RecursiveDirectoryIterator($realProfileDir, RecursiveDirectoryIterator::SKIP_DOTS);
        $iterator = new RecursiveIteratorIterator($directoryIterator, RecursiveIteratorIterator::SELF_FIRST);

        foreach ($iterator as $item) {
            $filePath = $item->getRealPath();
            if ($filePath === false) {
                continue;
            }

            $relativePath = str_replace('\\', '/', substr($filePath, strlen($realProfileDir) + 1));

            if ($this->shouldExcludeFromZip($relativePath)) {
                continue;
            }

            if ($item->isDir()) {
                $zip->addEmptyDir($relativePath);
            } elseif ($item->isFile()) {
                $zip->addFile($filePath, $relativePath);
            }
        }

        $zip->close();

        Log::info("SessionManagerService: Xuất thành công file session zip gọn nhẹ cho kênh #{$channel->id} ({$zipFilePath})");

        return $zipFilePath;
    }

    /**
     * Kiểm tra đường dẫn tương đối có nằm trong danh sách thư mục cache nặng cần bỏ qua không.
     */
    protected function shouldExcludeFromZip(string $relativePath): bool
    {
        foreach ($this->excludedProfilePaths as $excludedSegment) {
            if (
                $relativePath === $excludedSegment
                || str_starts_with($relativePath, $excludedSegment . '/')
                || str_contains($relativePath, '/' . $excludedSegment . '/')
                || str_ends_with($relativePath, '/' . $excludedSegment)
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Giải nén file zip session trình duyệt vào thư mục profile của kênh với cơ chế chống Zip Slip.
     */
    public function importSessionZip(Channel $channel, string $uploadedZipPath): bool
    {
        if (!File::exists($uploadedZipPath)) {
            Log::error("SessionManagerService: Tệp zip tải lên không tồn tại: {$uploadedZipPath}");
            return false;
        }

        $zip = new ZipArchive();
        $openResult = $zip->open($uploadedZipPath);

        if ($openResult !== true) {
            Log::error("SessionManagerService: Tệp tải lên không phải file zip hợp lệ, mã lỗi: {$openResult}");
            return false;
        }

        $targetDir = $this->resolveProfilePath($channel);

        // Chuẩn bị thư mục đích
        if (!File::exists($targetDir)) {
            File::makeDirectory($targetDir, 0755, true);
        }

        // Kiểm tra an toàn chống lỗ hổng Zip Slip (Directory Traversal)
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);

            if (
                str_contains($entryName, '../')
                || str_contains($entryName, '..\\')
                || str_starts_with($entryName, '/')
                || str_starts_with($entryName, '\\')
                || str_contains($entryName, ':')
            ) {
                Log::error("SessionManagerService: Phát hiện lỗ hổng Zip Slip trong file zip: {$entryName}");
                $zip->close();
                return false;
            }
        }

        // Tiến hành giải nén từng tệp
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = $zip->getNameIndex($i);
            $destinationPath = $targetDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $entryName);

            if (str_ends_with($entryName, '/') || str_ends_with($entryName, '\\')) {
                if (!File::exists($destinationPath)) {
                    File::makeDirectory($destinationPath, 0755, true);
                }
            } else {
                $entryDir = dirname($destinationPath);
                if (!File::exists($entryDir)) {
                    File::makeDirectory($entryDir, 0755, true);
                }

                $content = $zip->getFromIndex($i);
                if ($content !== false) {
                    File::put($destinationPath, $content);
                }
            }
        }

        $zip->close();

        // Xóa file zip tạm nếu nằm trong temp_assets hoặc thư mục tạm của hệ thống
        if (File::exists($uploadedZipPath) && (str_contains($uploadedZipPath, 'temp_assets') || str_contains($uploadedZipPath, 'livewire-tmp'))) {
            File::delete($uploadedZipPath);
        }

        // Nếu trong file ZIP có sẵn session_state.json -> tự động đồng bộ luôn vào DB
        $this->syncSessionStateFromDisk($channel);

        // Cập nhật trạng thái kênh sang hoạt động
        $channel->update([
            'status' => 'active',
            'health_notes' => 'Đã nạp session trình duyệt thành công từ file ZIP.',
            'last_healthchecked_at' => now(),
        ]);

        Log::info("SessionManagerService: Nhập session ZIP thành công cho kênh #{$channel->id} vào {$targetDir}");

        return true;
    }
}
