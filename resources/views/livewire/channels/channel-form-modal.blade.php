<div>
    <!-- [Design Read]: Apple HIG Dark Mode channel editor sheet with live direction preview card, segmented driver cards, and WCAG AA contrast. -->
    @if ($isOpen)
        <div class="fixed inset-0 z-50 overflow-y-auto" role="dialog" aria-modal="true">
            <div class="fixed inset-0 bg-black/60 backdrop-blur-md transition-opacity" wire:click="closeModal"></div>

            <div class="flex min-h-full items-center justify-center p-4 text-center sm:p-0">
                <div class="relative transform overflow-hidden rounded-2xl bg-[#1C1C1E] border border-[#2E2E32] text-left shadow-apple-modal transition-all sm:my-8 sm:w-full sm:max-w-xl">
                    <!-- Header -->
                    <div class="px-6 py-4 border-b border-[#2E2E32] flex items-center justify-between bg-[#161618]">
                        <h3 class="text-sm font-bold text-[#F5F5F7]">
                            {{ $channelId ? 'Cập Nhật Kênh Phân Phối' : 'Thêm Kênh Phân Phối Mới' }}
                        </h3>
                        <button type="button" wire:click="closeModal" class="w-6 h-6 rounded-full bg-[#242426] flex items-center justify-center text-[#8E8E93] hover:text-[#F5F5F7] text-xs">
                            ✕
                        </button>
                    </div>

                    <!-- Form -->
                    <form wire:submit="save">
                        <div class="px-6 py-5 space-y-4 max-h-[75vh] overflow-y-auto">
                            <!-- Platform & Channel Name -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-[#8E8E93] mb-1">
                                        Nền Tảng
                                    </label>
                                    <select wire:model.live="platform" class="w-full px-3 py-2 bg-[#121214] border border-[#2E2E32] rounded-xl text-xs text-[#F5F5F7] focus:outline-none focus:border-[#0A84FF]">
                                        <option value="tiktok">TikTok (Playwright Automation)</option>
                                        <option value="shopee">Shopee Video (Playwright Automation)</option>
                                    </select>
                                    @error('platform') <span class="text-xs text-[#FF453A] mt-1 block">{{ $message }}</span> @enderror
                                </div>

                                <div>
                                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-[#8E8E93] mb-1">
                                        Tên Kênh (Username hoặc ID)
                                    </label>
                                    <input 
                                        type="text" 
                                        wire:model="channel_name" 
                                        placeholder="@review_gia_dung" 
                                        class="w-full px-3 py-2 bg-[#121214] border border-[#2E2E32] rounded-xl text-xs text-[#F5F5F7] placeholder-[#636366] focus:outline-none focus:border-[#0A84FF]">
                                    @error('channel_name') <span class="text-xs text-[#FF453A] mt-1 block">{{ $message }}</span> @enderror
                                </div>
                            </div>

                            <!-- Render Driver Selection -->
                            <div>
                                <label class="block text-[11px] font-semibold uppercase tracking-wider text-[#8E8E93] mb-2">
                                    Động Cơ Dựng Video (Render Driver)
                                </label>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <label class="cursor-pointer border rounded-2xl p-3 flex flex-col justify-between transition-all {{ $render_driver === 'ffmpeg' ? 'bg-[#0A84FF]/15 border-[#0A84FF] shadow-apple-card' : 'bg-[#121214] border-[#2E2E32] hover:border-[#636366]' }}">
                                        <div class="flex items-center space-x-2">
                                            <input type="radio" wire:model.live="render_driver" value="ffmpeg" class="text-[#0A84FF] focus:ring-[#0A84FF]">
                                            <span class="font-bold text-xs text-[#F5F5F7]">FFmpeg Renderer</span>
                                        </div>
                                        <p class="text-[11px] text-[#8E8E93] mt-2 leading-relaxed">
                                            Dựng video tự động cục bộ 9:16 (Kho asset, TTS Edge & Subtitles).
                                        </p>
                                    </label>

                                    <label class="cursor-pointer border rounded-2xl p-3 flex flex-col justify-between transition-all {{ $render_driver === 'muse_sheet_bridge' ? 'bg-[#FF9F0A]/15 border-[#FF9F0A] shadow-apple-card' : 'bg-[#121214] border-[#2E2E32] hover:border-[#636366]' }}">
                                        <div class="flex items-center space-x-2">
                                            <input type="radio" wire:model.live="render_driver" value="muse_sheet_bridge" class="text-[#FF9F0A] focus:ring-[#FF9F0A]">
                                            <span class="font-bold text-xs text-[#F5F5F7]">MuseAI Sheet Bridge</span>
                                        </div>
                                        <p class="text-[11px] text-[#8E8E93] mt-2 leading-relaxed">
                                            Kịch bản 60s (6 cảnh x 10s) đẩy qua Google Sheet, kéo video về kho 5TB.
                                        </p>
                                    </label>
                                </div>
                                @error('render_driver') <span class="text-xs text-[#FF453A] mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <!-- Content Stream & Status -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-[#8E8E93] mb-1">
                                        Mạch Nội Dung Cố Định (Content Stream)
                                    </label>
                                    <select wire:model="content_stream" class="w-full px-3 py-2 bg-[#121214] border border-[#2E2E32] rounded-xl text-xs text-[#F5F5F7] focus:outline-none focus:border-[#0A84FF]">
                                        <option value="product_sales">Bán hàng & Review Sản Phẩm (Product Sales)</option>
                                        <option value="science">Khoa Học & Hiện Tượng Đời Sống (Science)</option>
                                        <option value="medical_health">Y Khoa & Chăm Sóc Sức Khỏe (Medical Health)</option>
                                        <option value="universe">Thiên Văn & Bí Ẩn Vũ Trụ (Universe)</option>
                                        <option value="spirituality">Tâm Linh & Triết Lý Nhân Sinh (Spirituality)</option>
                                        <option value="custom">Mạch Nội Dung Tùy Chỉnh (Custom)</option>
                                    </select>
                                    @error('content_stream') <span class="text-xs text-[#FF453A] mt-1 block">{{ $message }}</span> @enderror
                                </div>

                                <div>
                                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-[#8E8E93] mb-1">
                                        Trạng Thái Kênh
                                    </label>
                                    <select wire:model="status" class="w-full px-3 py-2 bg-[#121214] border border-[#2E2E32] rounded-xl text-xs text-[#F5F5F7] focus:outline-none focus:border-[#0A84FF]">
                                        <option value="active">Hoạt động bình thường (Active)</option>
                                        <option value="paused">Tạm dừng đăng (Paused)</option>
                                        <option value="needs_relogin">Cần đăng nhập lại (Needs Relogin)</option>
                                    </select>
                                    @error('status') <span class="text-xs text-[#FF453A] mt-1 block">{{ $message }}</span> @enderror
                                </div>
                            </div>

                            <!-- Custom Prompt Directive -->
                            <div>
                                <div class="flex items-center justify-between mb-1">
                                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-[#8E8E93]">
                                        Chỉ Thị Prompt Khóa Cứng (Custom Prompt Directive)
                                    </label>
                                    <button 
                                        type="button" 
                                        wire:click="previewSampleScript" 
                                        wire:loading.attr="disabled"
                                        class="text-[11px] font-semibold text-[#0A84FF] hover:underline disabled:opacity-50">
                                        <span wire:loading.remove wire:target="previewSampleScript">▶ Sinh Kịch Bản Mẫu Kiểm Tra Hướng</span>
                                        <span wire:loading wire:target="previewSampleScript">⏳ Đang gọi Gemini sinh kịch bản...</span>
                                    </button>
                                </div>
                                <textarea 
                                    wire:model="custom_prompt_directive" 
                                    rows="3" 
                                    placeholder="Ví dụ: Giai đoạn đầu xây kênh làm phim ngắn bí ẩn vũ trụ. Khi chuyển sang bán hàng đổi Type -> Affiliate và sửa prompt này để bán sản phẩm..." 
                                    class="w-full px-3 py-2 bg-[#121214] border border-[#2E2E32] rounded-xl text-xs text-[#F5F5F7] placeholder-[#636366] focus:outline-none focus:border-[#0A84FF]"></textarea>
                                <span class="text-[10px] text-[#8E8E93] mt-0.5 block">Khi đổi Loại kênh (Growth ↔ Affiliate) hoặc đổi Prompt này, video mẫu sinh ra sẽ đổi hướng ngay lập tức.</span>
                                @error('custom_prompt_directive') <span class="text-xs text-[#FF453A] mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            @if ($previewError)
                                <div class="p-3 rounded-xl bg-[#FF453A]/10 border border-[#FF453A]/30 text-xs text-[#FF453A]">
                                    {{ $previewError }}
                                </div>
                            @endif

                            @if ($samplePreview)
                                <div class="p-3.5 rounded-xl bg-[#121214] border border-[#0A84FF]/40 space-y-2">
                                    <div class="flex items-center justify-between">
                                        <span class="text-[10px] font-bold uppercase tracking-wider text-[#0A84FF]">
                                            KỊCH BẢN MẪU THEO CẤU HÌNH HIỆN TẠI ({{ strtoupper($type) }} / {{ $content_stream }})
                                        </span>
                                        <span class="text-[10px] font-mono text-[#8E8E93]">
                                            {{ count($samplePreview['visual_prompts'] ?? []) }} phân cảnh
                                        </span>
                                    </div>
                                    <div class="text-xs font-semibold text-[#F5F5F7]">{{ $samplePreview['title'] ?? '' }}</div>
                                    <div class="text-[11px] text-[#FF9F0A]">Hook: "{{ $samplePreview['hook_text'] ?? '' }}"</div>
                                    <div class="text-[11px] text-[#A1A1A6] leading-relaxed">{{ $samplePreview['voice_script'] ?? '' }}</div>
                                </div>
                            @endif

                            <!-- Channel Type Cards -->
                            <div>
                                <label class="block text-[11px] font-semibold uppercase tracking-wider text-[#8E8E93] mb-2">
                                    Phân Loại Kênh (Có thể chuyển đổi khi kênh lớn)
                                </label>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <label class="cursor-pointer border rounded-2xl p-3 flex flex-col justify-between transition-all {{ $type === 'growth' ? 'bg-[#30D158]/15 border-[#30D158] shadow-apple-card' : 'bg-[#121214] border-[#2E2E32] hover:border-[#636366]' }}">
                                        <div class="flex items-center space-x-2">
                                            <input type="radio" wire:model.live="type" value="growth" class="text-[#30D158] focus:ring-[#30D158]">
                                            <span class="font-bold text-xs text-[#F5F5F7]">Growth (Xây Kênh)</span>
                                        </div>
                                        <p class="text-[11px] text-[#8E8E93] mt-2 leading-relaxed">
                                            Kéo view / làm series phim. <strong class="text-[#FF453A]">Tuyệt đối không gắn giỏ hàng.</strong>
                                        </p>
                                    </label>

                                    <label class="cursor-pointer border rounded-2xl p-3 flex flex-col justify-between transition-all {{ $type === 'affiliate' ? 'bg-[#0A84FF]/15 border-[#0A84FF] shadow-apple-card' : 'bg-[#121214] border-[#2E2E32] hover:border-[#636366]' }}">
                                        <div class="flex items-center space-x-2">
                                            <input type="radio" wire:model.live="type" value="affiliate" class="text-[#0A84FF] focus:ring-[#0A84FF]">
                                            <span class="font-bold text-xs text-[#F5F5F7]">Affiliate (Bán Hàng)</span>
                                        </div>
                                        <p class="text-[11px] text-[#8E8E93] mt-2 leading-relaxed">
                                            Chuyển đổi đơn hàng AIDA. <strong class="text-[#0A84FF]">Bắt buộc ghim link giỏ hàng.</strong>
                                        </p>
                                    </label>
                                </div>
                                @error('type') <span class="text-xs text-[#FF453A] mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <!-- Browser Profile Path -->
                            <div>
                                <label class="block text-[11px] font-semibold uppercase tracking-wider text-[#8E8E93] mb-1">
                                    Profile Trình Duyệt Playwright
                                </label>
                                <input 
                                    type="text" 
                                    wire:model="browser_profile_path" 
                                    class="w-full px-3 py-2 bg-[#121214] border border-[#2E2E32] rounded-xl text-xs font-mono text-[#F5F5F7] focus:outline-none focus:border-[#0A84FF]">
                                <span class="text-[10px] text-[#8E8E93] mt-1 block">Lưu trữ session cookie riêng biệt cho từng kênh để chống checkpoint.</span>
                                @error('browser_profile_path') <span class="text-xs text-[#FF453A] mt-1 block">{{ $message }}</span> @enderror
                            </div>

                            <!-- Limits & Intervals -->
                            <div class="grid grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-[#8E8E93] mb-1">
                                        Giới Hạn / Ngày (Video)
                                    </label>
                                    <input 
                                        type="number" 
                                        wire:model="daily_post_limit" 
                                        min="1" 
                                        max="50" 
                                        class="w-full px-3 py-2 bg-[#121214] border border-[#2E2E32] rounded-xl text-xs text-[#F5F5F7] focus:outline-none focus:border-[#0A84FF]">
                                    @error('daily_post_limit') <span class="text-xs text-[#FF453A] mt-1 block">{{ $message }}</span> @enderror
                                </div>

                                <div>
                                    <label class="block text-[11px] font-semibold uppercase tracking-wider text-[#8E8E93] mb-1">
                                        Giãn Cách Tối Thiểu (Phút)
                                    </label>
                                    <input 
                                        type="number" 
                                        wire:model="min_interval_minutes" 
                                        min="30" 
                                        max="1440" 
                                        class="w-full px-3 py-2 bg-[#121214] border border-[#2E2E32] rounded-xl text-xs text-[#F5F5F7] focus:outline-none focus:border-[#0A84FF]">
                                    @error('min_interval_minutes') <span class="text-xs text-[#FF453A] mt-1 block">{{ $message }}</span> @enderror
                                </div>
                            </div>
                        </div>

                        <!-- Footer -->
                        <div class="px-6 py-4 border-t border-[#2E2E32] flex items-center justify-end space-x-3 bg-[#161618]">
                            <button 
                                type="button" 
                                wire:click="closeModal" 
                                class="px-4 py-2 rounded-xl text-xs font-medium bg-[#242426] hover:bg-[#2C2C2E] text-[#8E8E93] hover:text-[#F5F5F7] transition-colors">
                                Hủy Bỏ
                            </button>
                            <button 
                                type="submit" 
                                class="px-4 py-2 rounded-xl text-xs font-semibold bg-[#0A84FF] hover:bg-[#0077ED] text-white transition-all shadow-apple-btn">
                                Lưu Kênh
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
</div>
