<div class="space-y-6 max-w-7xl mx-auto">
    <!-- [Design Read]: Apple HIG Dark Mode channels dashboard with DB-backed Session JSON Exporter/Importer, Series Film AI Builder modal, and Headless Healthcheck. -->
    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h2 class="text-2xl font-bold tracking-tight text-[#F5F5F7]">Kênh Phân Phối</h2>
            <p class="text-xs text-[#8E8E93] mt-0.5">
                Cấu hình chủ đề từng kênh, tạo Series phim AI nhiều tập, quản lý Session JSON gắn Production & điều phối lịch đăng.
            </p>
        </div>
        <button 
            type="button" 
            wire:click="$dispatch('open-channel-modal')" 
            class="inline-flex items-center justify-center px-4 py-2 rounded-xl text-xs font-semibold bg-[#FFFFFF] hover:bg-[#EBEBED] text-[#000000] transition-all shadow-apple-btn active:scale-[0.98]">
            <svg class="w-3.5 h-3.5 mr-1.5 text-[#000000]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"/>
            </svg>
            Thêm Kênh Mới
        </button>
    </div>

    <!-- Alert / Toast -->
    @if ($feedbackMessage)
        <div class="p-3.5 rounded-2xl bg-[#242426] border border-[#38383A] text-[#F5F5F7] text-xs flex items-center justify-between shadow-apple-card">
            <div class="flex items-center space-x-2">
                <svg class="w-4 h-4 text-[#FFFFFF] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>
                </svg>
                <span class="font-medium">{{ $feedbackMessage }}</span>
            </div>
            <button type="button" wire:click="$set('feedbackMessage', null)" class="text-[#8E8E93] hover:text-[#FFFFFF] text-sm">✕</button>
        </div>
    @endif

    <!-- Search & Filter Bar -->
    <div class="p-3 rounded-2xl bg-[#18181B] border border-[#26262A] shadow-apple-card flex flex-col md:flex-row gap-3 items-center justify-between">
        <div class="w-full md:w-80 relative">
            <input 
                type="text" 
                wire:model.live.debounce.300ms="search" 
                placeholder="Tìm theo tên kênh hoặc đường dẫn profile..." 
                class="w-full pl-9 pr-4 py-1.5 bg-[#121214] border border-[#26262A] rounded-xl text-xs text-[#F5F5F7] placeholder-[#636366] focus:outline-none focus:border-[#FFFFFF] transition-all">
            <div class="absolute left-3 top-2 text-[#8E8E93]">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
            </div>
        </div>

        <div class="flex items-center space-x-2 w-full md:w-auto">
            <select wire:model.live="platformFilter" class="px-3 py-1.5 bg-[#121214] border border-[#26262A] rounded-xl text-xs text-[#F5F5F7] focus:outline-none focus:border-[#FFFFFF] shadow-apple-btn">
                <option value="">Tất cả Nền tảng</option>
                <option value="tiktok">TikTok</option>
                <option value="shopee">Shopee</option>
            </select>

            <select wire:model.live="typeFilter" class="px-3 py-1.5 bg-[#121214] border border-[#26262A] rounded-xl text-xs text-[#F5F5F7] focus:outline-none focus:border-[#FFFFFF] shadow-apple-btn">
                <option value="">Tất cả Loại kênh</option>
                <option value="growth">Growth (Xây kênh)</option>
                <option value="affiliate">Affiliate (Bán hàng)</option>
            </select>
        </div>
    </div>

    <!-- Data Table -->
    <div wire:loading.class="opacity-60 transition-opacity" class="rounded-2xl border border-[#26262A] bg-[#18181B] overflow-hidden shadow-apple-card">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs text-[#F5F5F7]">
                <thead class="bg-[#121214] text-[11px] font-semibold text-[#8E8E93] uppercase tracking-wider border-b border-[#26262A]">
                    <tr>
                        <th class="px-6 py-3">Nền tảng</th>
                        <th class="px-6 py-3">Tên Kênh</th>
                        <th class="px-6 py-3">Hướng Kênh & Chủ Đề</th>
                        <th class="px-6 py-3">Giới hạn / Giãn cách</th>
                        <th class="px-6 py-3">Lần đăng cuối</th>
                        <th class="px-6 py-3">Trạng thái Phiên</th>
                        <th class="px-6 py-3 text-right">Thao tác</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#202024]">
                    @forelse ($channels as $channel)
                        <tr class="hover:bg-[#1C1C1E] transition-colors">
                            <td class="px-6 py-3.5 whitespace-nowrap">
                                @if ($channel->platform === 'tiktok')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-[#242426] border border-[#38383A] text-white">
                                        TikTok
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-[#242426] text-[#FF9F0A] border border-[#FF9F0A]/30">
                                        Shopee
                                    </span>
                                @endif
                            </td>
                            <td class="px-6 py-3.5 whitespace-nowrap">
                                <div class="font-semibold text-[#F5F5F7]">{{ $channel->channel_name }}</div>
                                <div class="text-[11px] text-[#8E8E93] font-mono truncate max-w-xs" title="{{ $channel->browser_profile_path }}">
                                    {{ $channel->browser_profile_path }}
                                </div>
                            </td>
                            <td class="px-6 py-3.5 whitespace-nowrap">
                                <div class="flex items-center space-x-1.5">
                                    @if ($channel->type === 'growth')
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-[#30D158]/15 text-[#30D158] border border-[#30D158]/30">
                                            Growth (Xây kênh)
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-medium bg-[#0A84FF]/15 text-[#0A84FF] border border-[#0A84FF]/30">
                                            Affiliate (Bán hàng)
                                        </span>
                                    @endif
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-mono bg-[#242426] text-[#F5F5F7] border border-[#38383A]">
                                        {{ $channel->content_stream ?: 'product_sales' }}
                                    </span>
                                </div>
                                <div class="text-[10px] text-[#8E8E93] mt-1 font-mono">
                                    Driver: {{ $channel->render_driver === 'muse_sheet_bridge' ? 'MuseAI 60s Sheet' : 'FFmpeg Local' }}
                                </div>
                            </td>
                            <td class="px-6 py-3.5 whitespace-nowrap font-mono text-[11px] text-[#A1A1A6]">
                                <div><strong class="text-[#F5F5F7]">{{ $channel->daily_post_limit }}</strong> video/ngày</div>
                                <div class="text-[#8E8E93]">Giãn cách: {{ $channel->min_interval_minutes }}p</div>
                            </td>
                            <td class="px-6 py-3.5 whitespace-nowrap text-[#8E8E93]">
                                {{ $channel->last_posted_at ? $channel->last_posted_at->diffForHumans() : 'Chưa đăng' }}
                            </td>
                            <td class="px-6 py-3.5 whitespace-nowrap">
                                <button 
                                    type="button" 
                                    wire:click="toggleChannelStatus({{ $channel->id }})"
                                    title="Bấm để bật/tắt nhanh trạng thái Active / Tạm dừng"
                                    class="text-left focus:outline-none group">
                                    @if ($channel->status === 'active')
                                        <div>
                                            <span class="inline-flex items-center text-[11px] font-medium text-[#30D158] group-hover:underline">
                                                <span class="w-1.5 h-1.5 rounded-full bg-[#30D158] mr-1.5 shadow-[0_0_6px_rgba(48,209,88,0.5)]"></span> Đã kết nối (Active)
                                            </span>
                                            @if (!empty($channel->session_state))
                                                <div class="text-[10px] text-[#30D158]/80 mt-0.5 font-mono">
                                                    ✓ DB Session Synced
                                                </div>
                                            @endif
                                        </div>
                                    @elseif ($channel->status === 'paused')
                                        <span class="inline-flex items-center text-[11px] font-medium text-[#FF9F0A] group-hover:underline">
                                            <span class="w-1.5 h-1.5 rounded-full bg-[#FF9F0A] mr-1.5"></span> Tạm dừng (Click để bật)
                                        </span>
                                    @else
                                        <div>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-[#242426] text-[#FF453A] border border-[#FF453A]/40 group-hover:border-[#30D158] group-hover:text-[#30D158] transition-colors">
                                                Cần Đăng Nhập (Click kích hoạt)
                                            </span>
                                            @if ($channel->health_notes)
                                                <div class="text-[10px] text-[#8E8E93] mt-0.5 truncate max-w-[140px]" title="{{ $channel->health_notes }}">
                                                    {{ $channel->health_notes }}
                                                </div>
                                            @endif
                                        </div>
                                    @endif
                                </button>
                            </td>
                            <td class="px-6 py-3.5 whitespace-nowrap text-right space-x-1">
                                <!-- Nút Tạo Series Phim AI -->
                                <button 
                                    type="button" 
                                    wire:click="openSeriesModal({{ $channel->id }})" 
                                    title="Khởi tạo Series phim AI nhiều tập (VD: 5 tập x 60s) theo chủ đề kênh"
                                    class="inline-flex items-center px-2.5 py-1 rounded-lg bg-[#FF9F0A]/15 hover:bg-[#FF9F0A]/25 text-[#FF9F0A] border border-[#FF9F0A]/30 font-medium transition-colors">
                                    Series AI
                                </button>

                                <!-- Nút Quản Lý Session -->
                                <button 
                                    type="button" 
                                    wire:click="openSessionModal({{ $channel->id }})" 
                                    title="Quản lý Session: In Session JSON gắn Production, Sync DB, Export/Import ZIP & Healthcheck"
                                    class="inline-flex items-center px-2.5 py-1 rounded-lg bg-[#242426] hover:bg-[#2E2E32] text-[#F5F5F7] border border-[#38383A] font-medium transition-colors shadow-apple-btn active:scale-[0.98]">
                                    Session
                                </button>

                                <!-- Nút Mở Trình Duyệt Đăng Nhập Trực Tiếp (Local GUI) -->
                                <button 
                                    type="button" 
                                    wire:click="openBrowserLogin({{ $channel->id }})" 
                                    wire:loading.attr="disabled"
                                    title="Mở trình duyệt Playwright trên máy Local để đăng nhập tài khoản"
                                    class="inline-flex items-center px-2 py-1 rounded-lg bg-[#18181B] hover:bg-[#242426] text-[#8E8E93] hover:text-[#F5F5F7] border border-[#2E2E32] transition-colors disabled:opacity-50">
                                    Login GUI
                                </button>

                                <button 
                                    type="button" 
                                    wire:click="$dispatch('open-channel-modal', { id: {{ $channel->id }} })" 
                                    class="px-2 py-1 rounded-lg bg-[#242426] hover:bg-[#2E2E32] text-[#F5F5F7] font-medium transition-colors">
                                    Sửa
                                </button>

                                <button 
                                    type="button" 
                                    wire:confirm="Bạn có chắc chắn muốn xóa kênh này?" 
                                    wire:click="deleteChannel({{ $channel->id }})" 
                                    class="px-2 py-1 rounded-lg bg-[#242426] hover:bg-[#2E2E32] text-[#FF453A] font-medium transition-colors">
                                    Xóa
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-8 text-center text-[#8E8E93]">
                                Chưa có kênh nào. Bấm "Thêm Kênh Mới" để bắt đầu!
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal Quản Lý Session Trình Duyệt (Sprint 6 + Portable DB Session JSON) -->
    @if ($managingSessionChannelId)
        <div class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
            <div class="fixed inset-0 bg-black/80 backdrop-blur-md transition-opacity" wire:click="closeSessionModal"></div>

            <div class="flex min-h-full items-center justify-center p-4 text-center sm:p-0">
                <div class="relative transform overflow-hidden rounded-2xl bg-[#1C1C1E] border border-[#2E2E32] text-left shadow-apple-modal transition-all sm:my-8 sm:w-full sm:max-w-2xl">
                    <!-- Modal Header -->
                    <div class="px-6 py-4 border-b border-[#2E2E32] flex items-center justify-between bg-[#161618]">
                        <div>
                            <div class="flex items-center space-x-2">
                                <h3 class="text-sm font-bold text-[#F5F5F7]">
                                    Quản Lý Session: {{ $managingSessionChannelName }}
                                </h3>
                                <span class="px-2 py-0.5 rounded text-[10px] font-mono font-bold uppercase bg-[#242426] text-[#FFFFFF] border border-[#38383A]">
                                    {{ strtoupper($managingSessionPlatform) }}
                                </span>
                            </div>
                            <div class="text-[11px] text-[#8E8E93] mt-0.5">
                                Trạng thái: <strong class="{{ $managingSessionStatus === 'active' ? 'text-[#30D158]' : 'text-[#FF453A]' }}">{{ $managingSessionStatus }}</strong>
                                • Lần kiểm tra cuối: <span class="font-mono text-[#F5F5F7]">{{ $managingSessionLastChecked }}</span>
                            </div>
                        </div>
                        <button type="button" wire:click="closeSessionModal" class="w-6 h-6 rounded-full bg-[#242426] flex items-center justify-center text-[#8E8E93] hover:text-[#F5F5F7] text-xs">
                            ✕
                        </button>
                    </div>

                    <!-- Modal Body -->
                    <div class="px-6 py-5 space-y-4 max-h-[75vh] overflow-y-auto">
                        <!-- SECTION 1: TRẠNG THÁI DB SESSION & ĐỒNG BỘ LOCAL -> DB -->
                        <div class="p-4 rounded-xl bg-[#121214] border border-[#2E2E32] space-y-3">
                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <h4 class="text-xs font-bold text-[#F5F5F7] uppercase tracking-wider">1. Đồng Bộ Session JSON Vào Database (Chống Mất Khi Redeploy)</h4>
                                    <p class="text-[11px] text-[#8E8E93] mt-0.5">
                                        @if (!empty($managingSessionMeta['has_db_state']))
                                            <span class="text-[#30D158] font-semibold">✓ Đã lưu trong Neon DB ({{ $managingSessionMeta['cookie_count'] ?? 0 }} cookies)</span>
                                            @if (!empty($managingSessionMeta['updated_at']))
                                                • Cập nhật: {{ $managingSessionMeta['updated_at'] }}
                                            @endif
                                        @else
                                            <span class="text-[#FF9F0A]">Chưa có Session JSON trong Database.</span> Sau khi Login GUI ở Local xong, bấm nút bên phải để đẩy vào DB.
                                        @endif
                                    </p>
                                </div>
                                <button 
                                    type="button" 
                                    wire:click="syncDiskSessionToDb" 
                                    class="px-3 py-1.5 rounded-xl text-xs font-semibold bg-[#30D158]/20 hover:bg-[#30D158]/30 text-[#30D158] border border-[#30D158]/40 whitespace-nowrap transition-colors">
                                    Đồng Bộ Disk → DB
                                </button>
                            </div>
                        </div>

                        <!-- SECTION 2: IN / COPY / NẠP SESSION JSON CHO PRODUCTION -->
                        <div class="p-4 rounded-xl bg-[#121214] border border-[#2E2E32] space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h4 class="text-xs font-bold text-[#F5F5F7] uppercase tracking-wider">2. In / Xuất & Nạp Session JSON Gắn Production</h4>
                                    <p class="text-[11px] text-[#8E8E93] mt-0.5">
                                        In ra chuỗi JSON gọn nhẹ (~10-50KB chứa cookies + localStorage) để dán trực tiếp lên server Production mà không cần mở trình duyệt.
                                    </p>
                                </div>
                                <div class="flex items-center space-x-2">
                                    <button 
                                        type="button" 
                                        wire:click="loadExportedSessionJson" 
                                        class="px-3 py-1.5 rounded-xl text-xs font-medium bg-[#242426] hover:bg-[#2E2E32] text-[#F5F5F7] border border-[#38383A] whitespace-nowrap">
                                        In Session JSON
                                    </button>
                                    <button 
                                        type="button" 
                                        wire:click="exportSessionJsonFile({{ $managingSessionChannelId }})" 
                                        class="px-3 py-1.5 rounded-xl text-xs font-medium bg-[#242426] hover:bg-[#2E2E32] text-[#0A84FF] border border-[#0A84FF]/30 whitespace-nowrap">
                                        Tải .JSON
                                    </button>
                                </div>
                            </div>

                            @if ($exportedSessionJson)
                                <div class="space-y-1.5">
                                    <div class="flex items-center justify-between">
                                        <span class="text-[10px] font-mono text-[#30D158]">PORTABLE PLAYWRIGHT STORAGE STATE JSON:</span>
                                        <button 
                                            type="button" 
                                            x-data="{ copied: false }" 
                                            x-on:click="navigator.clipboard.writeText($refs.sessionJsonOut.value); copied = true; setTimeout(() => copied = false, 2000)" 
                                            class="px-2 py-0.5 rounded bg-[#242426] text-[10px] text-[#F5F5F7] border border-[#38383A]">
                                            <span x-show="!copied">Copy JSON</span>
                                            <span x-show="copied" class="text-[#30D158]">✓ Đã Copy!</span>
                                        </button>
                                    </div>
                                    <textarea 
                                        x-ref="sessionJsonOut" 
                                        readonly 
                                        rows="4" 
                                        class="w-full p-2.5 bg-[#09090B] border border-[#2E2E32] rounded-xl text-[11px] font-mono text-[#A1A1A6] focus:outline-none">{{ $exportedSessionJson }}</textarea>
                                </div>
                            @endif

                            <div class="pt-2 border-t border-[#202024] space-y-2">
                                <label class="block text-[11px] text-[#8E8E93]">
                                    Dán Session JSON (hỗ trợ cả Playwright JSON <code>{"cookies":[...]}</code> hoặc mảng JSON xuất từ extension Cookie-Editor trên Chrome thật):
                                </label>
                                <textarea 
                                    wire:model="importSessionJsonInput" 
                                    rows="2" 
                                    placeholder='{"cookies":[...]} hoặc [{"name":"sessionid","value":"...","domain":".tiktok.com"}]' 
                                    class="w-full p-2.5 bg-[#09090B] border border-[#2E2E32] rounded-xl text-[11px] font-mono text-[#F5F5F7] placeholder-[#636366] focus:outline-none focus:border-[#0A84FF]"></textarea>
                                <div class="flex justify-end">
                                    <button 
                                        type="button" 
                                        wire:click="importSessionJson" 
                                        class="px-3.5 py-1.5 rounded-xl text-xs font-semibold bg-[#0A84FF] hover:bg-[#0077ED] text-white transition-all">
                                        Nạp Session JSON Vào Server
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- SECTION 3: KIỂM TRA SỨC KHỎE PHIÊN ĐĂNG NHẬP -->
                        <div class="p-4 rounded-xl bg-[#121214] border border-[#2E2E32] space-y-3">
                            <div class="flex items-center justify-between">
                                <div>
                                    <h4 class="text-xs font-bold text-[#F5F5F7] uppercase tracking-wider">3. Kiểm Tra Sức Khỏe Phiên (Headless Healthcheck)</h4>
                                    <p class="text-[11px] text-[#8E8E93] mt-0.5">
                                        Chạy Playwright ngầm không mở màn hình để ping vào Creator và kiểm tra cookies còn sống hay không.
                                    </p>
                                </div>
                                <button 
                                    type="button" 
                                    wire:click="runHealthcheck({{ $managingSessionChannelId }})" 
                                    wire:loading.attr="disabled"
                                    class="inline-flex items-center px-3.5 py-1.5 rounded-xl text-xs font-semibold bg-[#FFFFFF] hover:bg-[#EBEBED] text-[#000000] transition-all shadow-apple-btn active:scale-[0.98] disabled:opacity-50 whitespace-nowrap">
                                    <span wire:loading.remove wire:target="runHealthcheck">Ping Kiểm Tra Ngay</span>
                                    <span wire:loading wire:target="runHealthcheck">Đang ping...</span>
                                </button>
                            </div>

                            @if ($healthcheckResult)
                                <div class="p-3 rounded-lg text-xs {{ $healthcheckResult['is_alive'] ? 'bg-[#30D158]/10 border border-[#30D158]/30 text-[#30D158]' : 'bg-[#FF453A]/10 border border-[#FF453A]/30 text-[#FF453A]' }}">
                                    <div class="font-bold">{{ $healthcheckResult['is_alive'] ? '✓ PHIÊN HOẠT ĐỘNG BÌNH THƯỜNG' : '✕ PHIÊN KHÔNG KHẢ DỤNG' }}</div>
                                    <div class="mt-1 text-[11px] opacity-90 leading-relaxed">{{ $healthcheckResult['message'] }}</div>
                                </div>
                            @endif
                        </div>

                        <!-- SECTION 4: XUẤT / NẠP PROFILE ZIP GỌN NHẸ (ĐÃ LỌC CACHE) -->
                        <div class="p-4 rounded-xl bg-[#121214] border border-[#2E2E32] space-y-3">
                            <div class="flex items-center justify-between gap-4">
                                <div>
                                    <h4 class="text-xs font-bold text-[#F5F5F7] uppercase tracking-wider">4. Backup / Khôi Phục Profile .ZIP Gọn Nhẹ (Đã Lọc Cache)</h4>
                                    <p class="text-[11px] text-[#8E8E93] mt-0.5">
                                        Tự động loại bỏ Cache/GPUCache nặng nề để file ZIP chỉ còn vài MB.
                                    </p>
                                </div>
                                <button 
                                    type="button" 
                                    wire:click="exportSession({{ $managingSessionChannelId }})" 
                                    class="px-3.5 py-1.5 rounded-xl text-xs font-medium bg-[#242426] hover:bg-[#2E2E32] text-[#F5F5F7] border border-[#38383A] whitespace-nowrap">
                                    Tải File .ZIP
                                </button>
                            </div>

                            <div class="flex flex-col sm:flex-row items-center gap-3 pt-2 border-t border-[#202024]">
                                <input 
                                    type="file" 
                                    wire:model="sessionZipUpload" 
                                    accept=".zip" 
                                    class="w-full text-xs text-[#8E8E93] file:mr-3 file:py-1.5 file:px-3 file:rounded-xl file:border file:border-[#38383A] file:text-xs file:font-medium file:bg-[#242426] file:text-[#F5F5F7] hover:file:bg-[#2E2E32] file:cursor-pointer cursor-pointer">

                                <button 
                                    type="button" 
                                    wire:click="importSession" 
                                    wire:loading.attr="disabled"
                                    @if (!$sessionZipUpload) disabled @endif
                                    class="w-full sm:w-auto px-4 py-1.5 rounded-xl text-xs font-semibold bg-[#FFFFFF] hover:bg-[#EBEBED] text-[#000000] disabled:opacity-40 whitespace-nowrap">
                                    <span wire:loading.remove wire:target="importSession">Giải Nén & Nạp ZIP</span>
                                    <span wire:loading wire:target="importSession">Đang giải nén...</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Modal Footer -->
                    <div class="px-6 py-4 border-t border-[#2E2E32] flex items-center justify-end bg-[#161618]">
                        <button 
                            type="button" 
                            wire:click="closeSessionModal" 
                            class="px-4 py-2 rounded-xl text-xs font-medium text-[#8E8E93] hover:text-[#F5F5F7] transition-colors">
                            Đóng
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Modal Tạo Series Phim AI Nhiều Tập -->
    @if ($seriesChannelId)
        <div class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
            <div class="fixed inset-0 bg-black/80 backdrop-blur-md transition-opacity" wire:click="closeSeriesModal"></div>

            <div class="flex min-h-full items-center justify-center p-4 text-center sm:p-0">
                <div class="relative transform overflow-hidden rounded-2xl bg-[#1C1C1E] border border-[#2E2E32] text-left shadow-apple-modal transition-all sm:my-8 sm:w-full sm:max-w-xl">
                    <div class="px-6 py-4 border-b border-[#2E2E32] flex items-center justify-between bg-[#161618]">
                        <div>
                            <h3 class="text-sm font-bold text-[#F5F5F7]">
                                Khởi Tạo Series Phim AI Nhiều Tập
                            </h3>
                            <p class="text-[11px] text-[#8E8E93] mt-0.5">
                                Kênh: <strong class="text-[#F5F5F7]">{{ $seriesChannelName }}</strong> • Hướng: <span class="font-mono text-[#30D158]">{{ strtoupper($seriesChannelType) }}</span> • Mạch: <span class="font-mono text-[#0A84FF]">{{ $seriesChannelStream }}</span>
                            </p>
                        </div>
                        <button type="button" wire:click="closeSeriesModal" class="w-6 h-6 rounded-full bg-[#242426] flex items-center justify-center text-[#8E8E93] hover:text-[#F5F5F7] text-xs">
                            ✕
                        </button>
                    </div>

                    <form wire:submit="generateSeries">
                        <div class="px-6 py-5 space-y-4 max-h-[75vh] overflow-y-auto">
                            <div>
                                <label class="block text-[11px] font-semibold uppercase tracking-wider text-[#8E8E93] mb-1">
                                    Tên Bộ Series Phim AI
                                </label>
                                <input 
                                    type="text" 
                                    wire:model="seriesTitle" 
                                    placeholder="Ví dụ: Bí Ẩn Trạm Không Gian Bỏ Hoang" 
                                    class="w-full px-3 py-2 bg-[#121214] border border-[#2E2E32] rounded-xl text-xs text-[#F5F5F7] placeholder-[#636366] focus:outline-none focus:border-[#0A84FF]">
                                @error('seriesTitle') <span class="text-xs text-[#FF453A] mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-[#8E8E93] mb-1">
                                        Số Tập (Mỗi tập nối tiếp nhau)
                                    </label>
                                    <input 
                                        type="number" 
                                        wire:model="seriesTotalEpisodes" 
                                        min="1" 
                                        max="20" 
                                        class="w-full px-3 py-2 bg-[#121214] border border-[#2E2E32] rounded-xl text-xs text-[#F5F5F7] focus:outline-none focus:border-[#0A84FF]">
                                    @error('seriesTotalEpisodes') <span class="text-xs text-[#FF453A] mt-1 block">{{ $message }}</span> @enderror
                                </div>

                                <div>
                                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-[#8E8E93] mb-1">
                                        Thời Lượng / Tập (Giây)
                                    </label>
                                    <input 
                                        type="number" 
                                        wire:model="seriesEpisodeDuration" 
                                        min="15" 
                                        max="180" 
                                        class="w-full px-3 py-2 bg-[#121214] border border-[#2E2E32] rounded-xl text-xs text-[#F5F5F7] focus:outline-none focus:border-[#0A84FF]">
                                    @error('seriesEpisodeDuration') <span class="text-xs text-[#FF453A] mt-1 block">{{ $message }}</span> @enderror
                                </div>
                            </div>

                            <div>
                                <label class="block text-[11px] font-semibold uppercase tracking-wider text-[#8E8E93] mb-1">
                                    Cốt Truyện Tổng Thể (Story Premise)
                                </label>
                                <textarea 
                                    wire:model="seriesStoryPremise" 
                                    rows="3" 
                                    placeholder="Mô tả diễn biến từ Tập 1 đến Tập cuối để AI phân bổ cao trào hợp lý và không bị lặp nội dung..." 
                                    class="w-full px-3 py-2 bg-[#121214] border border-[#2E2E32] rounded-xl text-xs text-[#F5F5F7] placeholder-[#636366] focus:outline-none focus:border-[#0A84FF]"></textarea>
                                @error('seriesStoryPremise') <span class="text-xs text-[#FF453A] mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <div>
                                <label class="block text-[11px] font-semibold uppercase tracking-wider text-[#8E8E93] mb-1">
                                    Khóa Nhân Vật & Phong Cách Hình Ảnh (Character Bible)
                                </label>
                                <textarea 
                                    wire:model="seriesCharacterBible" 
                                    rows="2" 
                                    placeholder="Ví dụ: Phi hành gia Minh mặc đồ bảo hộ trắng sọc cam, phong cách điện ảnh tối màu 8K, giữ nguyên nhân vật xuyên suốt 5 tập..." 
                                    class="w-full px-3 py-2 bg-[#121214] border border-[#2E2E32] rounded-xl text-xs text-[#F5F5F7] placeholder-[#636366] focus:outline-none focus:border-[#0A84FF]"></textarea>
                                @error('seriesCharacterBible') <span class="text-xs text-[#FF453A] mt-1 block">{{ $message }}</span> @enderror
                            </div>
                        </div>

                        <div class="px-6 py-4 border-t border-[#2E2E32] flex items-center justify-end space-x-3 bg-[#161618]">
                            <button 
                                type="button" 
                                wire:click="closeSeriesModal" 
                                class="px-4 py-2 rounded-xl text-xs font-medium bg-[#242426] hover:bg-[#2C2C2E] text-[#8E8E93] hover:text-[#F5F5F7]">
                                Hủy Bỏ
                            </button>
                            <button 
                                type="submit" 
                                wire:loading.attr="disabled"
                                class="px-4 py-2 rounded-xl text-xs font-semibold bg-[#FF9F0A] hover:bg-[#FFB340] text-black transition-all">
                                <span wire:loading.remove wire:target="generateSeries">Sinh Chuỗi Tập Series Ngay</span>
                                <span wire:loading wire:target="generateSeries">Đang sinh từng tập nối tiếp...</span>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif

    <!-- Modal Form Component -->
    <livewire:channels.channel-form-modal />
</div>
