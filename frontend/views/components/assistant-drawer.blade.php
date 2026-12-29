@php
    $assistantRole = auth()->user()?->role ?? 'guest';
    $starterPrompts = match ($assistantRole) {
        'client', 'internal_client' => [
            'How do I check my booking status?',
            'Can I cancel a pending booking?',
            'What tracking statuses are shown for my request?',
        ],
        'finance' => [
            'Which insurance policies are expiring soon?',
            'How do I review Cost per KM?',
            'Can Finance edit or renew insurance policies?',
        ],
        'driver' => [
            'How do I log fuel or report an incident?',
            'How does shift check-in and overtime work?',
            'Where can I see my assigned trips?',
        ],
        'maintenance_staff' => [
            'What are the maintenance threshold and grace rules?',
            'How do work orders and spare parts work?',
            'Which insurance policies are expiring soon?',
        ],
        default => [
            'Why can a vehicle be blocked from dispatch?',
            'What are the maintenance threshold and grace rules?',
            'Which insurance policies are expiring soon?',
        ],
    };
    $assistantConfig = [
        'endpoint'  => route('assistant.chat'),
        'starters'  => $starterPrompts,
        'roleLabel' => str_replace('_', ' ', $assistantRole),
    ];
@endphp

<script>
    window.fleetcareAssistant = function (config) {
        return {
            open: false,
            busy: false,
            input: '',
            error: '',
            messages: [],
            endpoint: config.endpoint,
            starters: config.starters || [],
            roleLabel: config.roleLabel || 'user',
            async send(text) {
                const msg = (text ?? this.input).trim();
                if (!msg || this.busy) return;
                this.input = '';
                this.error = '';
                this.messages.push({ sender: 'user', text: msg, sources: [], mode: null });
                this.busy = true;
                this.$nextTick(() => this.scrollBottom());

                try {
                    const token = document.querySelector('meta[name=csrf-token]')?.content || '';
                    const res = await fetch(this.endpoint, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token,
                        },
                        body: JSON.stringify({ message: msg }),
                    });

                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        this.error = data.message || 'Unable to get a response right now. Please try again.';
                        return;
                    }

                    this.messages.push({
                        sender: 'assistant',
                        text: data.answer || 'No answer returned.',
                        sources: Array.isArray(data.sources) ? data.sources : [],
                        mode: data.mode || 'retrieval-only',
                    });
                } catch (e) {
                    this.error = 'Network error — could not reach the assistant.';
                } finally {
                    this.busy = false;
                    this.$nextTick(() => this.scrollBottom());
                }
            },
            scrollBottom() {
                const el = this.$refs.chatBody;
                if (el) el.scrollTop = el.scrollHeight;
            },
            formatMessage(raw) {
                const escaped = String(raw ?? '')
                    .replace(/&/g, '&amp;')
                    .replace(/</g, '&lt;')
                    .replace(/>/g, '&gt;')
                    .replace(/"/g, '&quot;')
                    .replace(/'/g, '&#39;');
                const lines = escaped.split(/\r?\n/);
                let html = '';
                let inList = false;
                const inline = (s) => s
                    .replace(/\*\*(.+?)\*\*/g, '<strong class="font-semibold">$1</strong>')
                    .replace(/\*([^*]+)\*/g, '<em>$1</em>')
                    .replace(/`([^`]+)`/g, '<code class="px-1 py-0.5 rounded bg-slate-100 dark:bg-slate-700 font-mono text-[11px]">$1</code>');

                for (const line of lines) {
                    const t = line.trim();
                    if (/^[-*_]{3,}$/.test(t)) {
                        if (inList) { html += '</ul>'; inList = false; }
                        continue;
                    }
                    const bullet = t.match(/^[-*•]\s+(.+)$/);
                    if (bullet) {
                        if (!inList) { html += '<ul class="list-disc pl-4 space-y-1 my-1">'; inList = true; }
                        html += '<li>' + inline(bullet[1]) + '</li>';
                    } else {
                        if (inList) { html += '</ul>'; inList = false; }
                        if (t === '') {
                            html += '<div class="h-1.5"></div>';
                        } else {
                            html += '<p>' + inline(t) + '</p>';
                        }
                    }
                }
                if (inList) html += '</ul>';
                return html;
            },
        };
    };
</script>

<div x-data='fleetcareAssistant(@json($assistantConfig))' class="z-40">

    {{-- Floating Toggle Button --}}
    <button type="button"
            x-show="!open"
            @click="open = true"
            aria-label="Open FleetCare Assistant"
            class="fixed bottom-5 right-5 z-40 inline-flex items-center gap-2 px-4 py-2.5 rounded-full bg-fleet-700 hover:bg-fleet-800 text-white text-sm font-semibold shadow-lg ring-1 ring-fleet-600/40 transition">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                  d="M8 10h.01M12 10h.01M16 10h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
        </svg>
        <span>Assistant</span>
    </button>

    {{-- Collapsible Slide-Over Drawer --}}
    <aside x-show="open"
           x-transition:enter="transition ease-out duration-200"
           x-transition:enter-start="translate-x-full opacity-0"
           x-transition:enter-end="translate-x-0 opacity-100"
           x-transition:leave="transition ease-in duration-150"
           x-transition:leave-start="translate-x-0 opacity-100"
           x-transition:leave-end="translate-x-full opacity-0"
           style="display:none"
           role="dialog"
           aria-label="FleetCare Read-Only Assistant"
           class="fixed inset-y-0 right-0 z-50 w-full max-w-md flex flex-col bg-white dark:bg-slate-900 border-l border-slate-200 dark:border-slate-700 shadow-2xl">

        {{-- Drawer Header --}}
        <div class="flex items-center justify-between px-4 py-3.5 bg-fleet-900 text-white border-b border-fleet-800">
            <div class="flex items-center gap-2.5 min-w-0">
                <div class="w-8 h-8 rounded-lg bg-fleet-600 flex items-center justify-center flex-shrink-0">
                    <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M9.663 17h4.673M12 3v1m6.364 1.636l-.707.707M21 12h-1M4 12H3m3.343-5.657l-.707-.707m2.828 9.9a5 5 0 117.072 0l-.548.547A3.374 3.374 0 0014 18.469V19a2 2 0 11-4 0v-.531c0-.895-.356-1.754-.988-2.386l-.548-.547z"/>
                    </svg>
                </div>
                <div class="min-w-0">
                    <h2 class="text-sm font-semibold leading-tight truncate">FleetCare Assistant</h2>
                    <p class="text-[11px] text-fleet-200 leading-tight capitalize">Read-only &middot; {{ $assistantRole ? str_replace('_', ' ', $assistantRole) : 'user' }}</p>
                </div>
            </div>
            <button type="button"
                    @click="open = false"
                    aria-label="Close Assistant"
                    class="p-1.5 rounded-lg text-fleet-200 hover:text-white hover:bg-fleet-800 transition">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        {{-- Chat Body --}}
        <div x-ref="chatBody" class="flex-1 overflow-y-auto px-4 py-4 space-y-3 bg-slate-50 dark:bg-slate-900">
            {{-- Welcome & Starter Prompts --}}
            <div x-show="messages.length === 0" class="space-y-3">
                <div class="p-3 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs text-slate-600 dark:text-slate-300 leading-relaxed">
                    Ask questions about FleetCare features, rules, or live status permitted for your role (<span class="font-semibold capitalize" x-text="roleLabel"></span>). Responses are strictly read-only and cite their source.
                </div>
                <div class="space-y-2">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Suggested questions</p>
                    <template x-for="prompt in starters" :key="prompt">
                        <button type="button"
                                @click="send(prompt)"
                                :disabled="busy"
                                class="w-full text-left px-3 py-2 rounded-lg bg-white dark:bg-slate-800 hover:bg-fleet-50 dark:hover:bg-slate-700 border border-slate-200 dark:border-slate-700 text-xs font-medium text-slate-700 dark:text-slate-200 transition disabled:opacity-50"
                                x-text="prompt"></button>
                    </template>
                </div>
            </div>

            {{-- Message Bubbles --}}
            <template x-for="(m, idx) in messages" :key="idx">
                <div :class="m.sender === 'user' ? 'flex justify-end' : 'flex justify-start'">
                    <div :class="m.sender === 'user'
                            ? 'max-w-[85%] rounded-2xl rounded-br-sm bg-fleet-700 text-white px-3.5 py-2.5 text-xs leading-relaxed whitespace-pre-line'
                            : 'max-w-[92%] rounded-2xl rounded-bl-sm bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-800 dark:text-slate-100 px-3.5 py-2.5 text-xs leading-relaxed space-y-2'">
                        <div x-show="m.sender === 'user'" class="whitespace-pre-line" x-text="m.text"></div>
                        <div x-show="m.sender !== 'user'" class="space-y-1" x-html="formatMessage(m.text)"></div>

                        {{-- Citation Badges (hidden when sources array is empty, e.g. greetings) --}}
                        <template x-if="m.sender === 'assistant' && Array.isArray(m.sources) && m.sources.length > 0">
                            <div class="flex flex-wrap gap-1.5 pt-2 border-t border-slate-100 dark:border-slate-700">
                                <template x-for="(s, sIdx) in m.sources" :key="sIdx">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-md bg-slate-100 dark:bg-slate-700 text-[10px] font-medium text-slate-600 dark:text-slate-300"
                                          :title="s.section"
                                          x-text="s.source"></span>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
            </template>

            {{-- Loading Indicator --}}
            <div x-show="busy" style="display:none" class="flex justify-start">
                <div class="inline-flex items-center gap-2 rounded-2xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 px-3.5 py-2 text-xs text-slate-500">
                    <span class="w-2 h-2 rounded-full bg-fleet-500 animate-pulse"></span>
                    <span>Searching authorized docs…</span>
                </div>
            </div>

            {{-- Error Banner --}}
            <div x-show="error" style="display:none" class="p-3 rounded-lg bg-red-50 dark:bg-red-900/30 border border-red-200 dark:border-red-800 text-xs text-red-700 dark:text-red-300" x-text="error"></div>
        </div>

        {{-- Input Form --}}
        <form @submit.prevent="send()" class="p-3 bg-white dark:bg-slate-900 border-t border-slate-200 dark:border-slate-700 flex items-end gap-2">
            <textarea x-model="input"
                      rows="1"
                      maxlength="1000"
                      placeholder="Ask a read-only question…"
                      @keydown.enter.exact.prevent="send()"
                      class="flex-1 resize-none rounded-lg border border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-800 px-3 py-2 text-xs text-slate-800 dark:text-slate-100 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-fleet-500"></textarea>
            <button type="submit"
                    :disabled="busy || !input.trim()"
                    class="px-3.5 py-2 rounded-lg bg-fleet-700 hover:bg-fleet-800 disabled:opacity-50 text-white text-xs font-semibold transition flex-shrink-0">
                Send
            </button>
        </form>
    </aside>
</div>
