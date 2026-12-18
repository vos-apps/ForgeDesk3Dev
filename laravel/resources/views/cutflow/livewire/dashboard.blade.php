<div>
    <div class="topbar">
        <div style="display:flex;align-items:baseline;gap:9px;">
            <span class="display" style="font-weight:700;font-size:18px;">CutFlow</span>
            <span class="mono" style="font-size:10.5px;letter-spacing:.12em;color:var(--muted);">SHOP FLOOR &middot; TABLET</span>
        </div>

        {{-- Signed-in crew — tap a chip to make them the credited operator for
             the next action, × signs that person out. "+" adds another. A
             fab_pin sign-in is required for job/cut-list access; with nobody
             signed in, only Manual Override is available (see below). --}}
        <div style="display:flex;align-items:center;gap:8px;flex-grow:1;justify-content:center;">
            @foreach ($crew as $person)
                <div wire:click="setActiveOperator('{{ $person['key'] }}')"
                     style="cursor:pointer;display:flex;align-items:center;gap:6px;padding:6px 6px 6px 12px;border-radius:999px;
                            background: {{ $person['key'] === $activeCrewKey ? 'var(--accent)' : '#2E3339' }};">
                    <span style="font-size:12.5px;font-weight:600;color:#fff;">{{ $person['name'] }}</span>
                    <span wire:click.stop="signOutOperator('{{ $person['key'] }}')"
                          style="width:18px;height:18px;border-radius:50%;background:rgba(255,255,255,.18);display:flex;align-items:center;justify-content:center;font-size:10px;color:#fff;">&#10005;</span>
                </div>
            @endforeach
            <div wire:click="openLogin" style="cursor:pointer;display:flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;background:#2E3339;color:#fff;font-size:12.5px;font-weight:600;">
                @if (empty($crew))
                    Sign In
                @else
                    <span style="width:18px;height:18px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:14px;line-height:1;">+</span>
                @endif
            </div>
        </div>

        <div style="display:flex;align-items:center;gap:14px;">
            {{-- TigerStop connection + last-known position. The amp has no
                 "read current position" query (see tiger-bridge's README),
                 so this is the last inches value we successfully commanded
                 it to — refreshed on load, after every move, and on a poll
                 so a dropped connection shows up without a move happening
                 first. The poll interval itself is dynamic (see
                 Dashboard::bridgePollIntervalMs()) — 3s while someone's
                 actively working the tablet, 20s otherwise. --}}
            <div wire:poll.{{ $tigerPollIntervalMs }}ms="pollTigerBridge"
                 style="display:flex;align-items:center;gap:7px;padding:5px 10px;border-radius:999px;background:var(--surface);border:1px solid var(--border);">
                <span style="width:8px;height:8px;border-radius:50%;background: {{ $tigerConnected ? 'var(--success)' : 'var(--danger)' }};"></span>
                <span style="font-size:11px;color:var(--muted);">TigerStop</span>
                <span class="mono" style="font-size:12.5px;font-weight:700;">
                    {{ $tigerPosition !== null ? number_format($tigerPosition, 3).'"' : '—' }}
                </span>
                @if ($tigerLimitMin !== null && $tigerLimitMax !== null)
                    <span class="mono" style="font-size:11px;color:var(--muted);" title="TigerStop travel limits (min – max)">
                        {{ rtrim(rtrim(number_format($tigerLimitMin, 3), '0'), '.') }}&ndash;{{ rtrim(rtrim(number_format($tigerLimitMax, 3), '0'), '.') }}"
                    </span>
                @endif
            </div>
            <a href="{{ route('cutflow.import.show') }}">Import List</a>
            <a href="{{ route('cutflow.settings') }}">Settings</a>
        </div>
    </div>

    @if ($tigerBridgeOutdated)
        <div style="padding:10px 24px;background:var(--warning-bg);border-bottom:1px solid var(--warning-border);color:var(--warning);font-size:12.5px;font-weight:600;">
            tiger-bridge on the shop machine is out of date (running {{ $tigerBridgeVersion ?? 'an unversioned build' }}, need {{ \App\Services\CutFlow\TigerBridgeClient::MIN_BRIDGE_VERSION }} or newer) &mdash; update it so a bad or garbled move is stopped before the stop can crash.
        </div>
    @endif

    @if (! $signedIn)
        <div style="padding:12px 24px;background:var(--accent-bg);border-bottom:1px solid var(--accent-border);color:var(--accent);font-size:12.5px;font-weight:600;">
            Sign in with your PIN to see job cut lists and plan sticks — Manual Override below still works without signing in.
        </div>
    @else
        {{-- Job selection summary — opens a searchable picker modal rather than
             listing every job inline, since shops can have 20-40 active jobs
             at once and a checkbox wall doesn't scale to that. --}}
        <div style="padding:10px 24px;background:var(--surface);border-bottom:1px solid var(--border);display:flex;align-items:center;gap:10px;">
            <span style="font-size:10.5px;letter-spacing:.08em;color:var(--muted);font-weight:600;">JOBS</span>

            <div wire:click="openJobsModal"
                 style="cursor:pointer;display:flex;align-items:center;gap:8px;padding:6px 14px;border-radius:999px;font-size:12.5px;font-weight:600;
                        background:var(--panel);color:var(--muted-2);border:1.5px solid var(--border);">
                @if ($totalJobCount === 0)
                    No jobs yet
                @elseif ($selectedJobs->isEmpty())
                    Select jobs&hellip;
                @elseif ($selectedJobs->count() <= 3)
                    {{ $selectedJobs->map(fn ($j) => $j->release_label ? "{$j->job_title} · {$j->release_label}" : $j->job_title)->join(', ') }}
                @else
                    {{ $selectedJobs->count() }} of {{ $totalJobCount }} jobs selected
                @endif
                <span style="color:var(--faint);">&#9662;</span>
            </div>

            @if ($selectedJobs->isNotEmpty())
                <div wire:click="openProgressModal"
                     style="cursor:pointer;padding:6px 14px;border-radius:999px;font-size:12.5px;font-weight:600;background:var(--panel);color:var(--muted-2);border:1.5px solid var(--border);">
                    &#128202; Progress
                </div>
            @endif

            @if ($totalJobCount === 0)
                <span style="font-size:12.5px;color:var(--muted);">— <a href="{{ route('cutflow.import.show') }}" style="color:var(--accent);">import a cut list</a> to create one.</span>
            @endif
        </div>
    @endif

    <div class="layout">

        @if ($signedIn)
            {{-- Left: the selected profile's cut list --}}
            <div class="sidebar">
                <div style="display:flex;align-items:center;justify-content:space-between;">
                    <h2 style="margin:0;">Cut List</h2>
                    <div wire:click="toggleShowCompleted"
                         style="cursor:pointer;display:flex;align-items:center;gap:6px;padding:5px 10px;border-radius:999px;font-size:11.5px;font-weight:600;
                                background: {{ $showCompleted ? 'var(--surface)' : 'var(--accent-bg)' }};
                                color: {{ $showCompleted ? 'var(--muted-2)' : 'var(--accent)' }};">
                        <span style="width:8px;height:8px;border-radius:50%;background: {{ $showCompleted ? 'var(--muted)' : 'var(--accent)' }};"></span>
                        {{ $showCompleted ? 'Showing completed' : 'Completed hidden' }}
                    </div>
                </div>
                <div class="hint">One profile at a time &mdash; a stick is one piece of raw material, it can't mix profiles</div>

                @if ($profiles->isEmpty())
                    <p style="font-size:12.5px;color:var(--muted);">No parts in the selected job(s) yet. <a href="{{ route('cutflow.import.show') }}">Import a cut list</a> to get started.</p>
                @else
                    @foreach ($profiles as $p)
                        @php
                            $isActive = $p->name === $activeProfileName && $p->finish === $activeProfileFinish;
                        @endphp
                        <div class="part-row profile-row @if($isActive) active @endif" style="flex-direction:column;align-items:stretch;padding:0;overflow:hidden;">
                            <div wire:click="switchProfile('{{ $p->name }}', '{{ $p->finish }}')"
                                 style="display:flex;align-items:center;justify-content:space-between;padding:14px;cursor:pointer;">
                                <div>
                                    <div class="name">{{ $p->finish ? "{$p->name} · {$p->finish}" : $p->name }}</div>
                                    <div class="dim mono">{{ $p->length_count }} length{{ $p->length_count === 1 ? '' : 's' }}</div>
                                </div>
                                <div style="display:flex;align-items:center;gap:10px;">
                                    <span class="mono" style="font-size:12px;">{{ $p->qty_remaining_total > 0 ? "{$p->qty_remaining_total} pcs" : 'done' }}</span>
                                    <span style="font-size:13px;color:var(--faint);">{!! $isActive ? '&#9662;' : '&#9656;' !!}</span>
                                </div>
                            </div>

                            @if ($isActive)
                                <div style="padding:0 14px 14px;">
                                    @if ($projection)
                                        <div style="padding:10px 12px;border-radius:9px;background:var(--surface);margin-bottom:10px;display:flex;flex-direction:column;gap:5px;">
                                            <div style="font-size:11.5px;color:var(--text-2);">
                                                <strong class="mono">{{ $projection['piecesOnStandardStock'] }}</strong> unassigned need
                                                <strong class="mono">{{ $projection['stickCount'] }}</strong> more {{ number_format($projection['standardLength'], 0) }}" sticks
                                                @if ($projection['stickCount'] > 0)
                                                    (~{{ number_format($projection['totalWasteInches'], 1) }}" waste)
                                                @endif
                                                @if ($projection['optimal'] === true)
                                                    &mdash; minimum
                                                @elseif ($projection['optimal'] === false)
                                                    &mdash; best found (minimum is {{ $projection['lowerBound'] }} or more)
                                                @endif
                                            </div>
                                            @if ($projection['overLength']->isNotEmpty())
                                                <div style="font-size:11.5px;color:var(--danger);font-weight:600;">
                                                    &#9888; {{ $projection['overLength']->sum('count') }} pc(s) exceed {{ number_format($projection['standardLength'], 0) }}" stock &mdash; order longer material:
                                                    @foreach ($projection['overLength'] as $ol)
                                                        {{ $ol['count'] }}&times;{{ number_format($ol['dimension_inches'], 3) }}"@if (!$loop->last), @endif
                                                    @endforeach
                                                </div>
                                            @endif
                                        </div>
                                    @endif

                                    @if ($parts->isEmpty() && $completedCount > 0)
                                        <div style="padding:14px 4px;font-size:12.5px;color:var(--muted);">
                                            All {{ $completedCount }} piece{{ $completedCount === 1 ? '' : 's' }} in this profile are done &mdash;
                                            <span wire:click="toggleShowCompleted" style="cursor:pointer;color:var(--accent);font-weight:600;">show completed</span> to see them.
                                        </div>
                                    @else
                                        <table class="dim-table">
                                            <thead>
                                                <tr><th>Length</th><th>Qty</th><th>Elevation</th><th>Use</th><th></th><th></th></tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($parts as $part)
                                                    @php
                                                        $isCurrent = $currentItem && $currentItem->part_id === $part->id;
                                                        $statusClass = match ($part->status_label) {
                                                            'Done' => 'done',
                                                            'In progress' => 'progress',
                                                            default => 'pending',
                                                        };
                                                    @endphp
                                                    <tr class="@if($isCurrent) current @endif">
                                                        <td class="mono">{{ number_format($part->dimension_inches, 3) }}"</td>
                                                        <td class="mono">{{ $part->qty_remaining }}/{{ $part->qty_original }}</td>
                                                        <td class="mono" style="color:var(--muted);">{{ $part->phase }}</td>
                                                        <td style="color:var(--muted-2);">{{ $part->description }}</td>
                                                        <td><span class="badge {{ $statusClass }}">{{ $part->status_label }}</span></td>
                                                        <td>
                                                            @if ($part->qty_remaining < $part->qty_original)
                                                                <span wire:click="openRecut" title="Recut a piece"
                                                                      style="cursor:pointer;display:inline-flex;align-items:center;justify-content:center;min-width:44px;min-height:44px;font-size:20px;color:var(--accent);">&#8635;</span>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                        @if (! $showCompleted && $completedCount > 0)
                                            <div style="padding:8px 4px 0;font-size:11.5px;color:var(--muted);">
                                                {{ $completedCount }} completed piece{{ $completedCount === 1 ? '' : 's' }} hidden &mdash;
                                                <span wire:click="toggleShowCompleted" style="cursor:pointer;color:var(--accent);font-weight:600;">show</span>
                                            </div>
                                        @endif
                                    @endif
                                </div>
                            @endif
                        </div>
                    @endforeach
                @endif
            </div>
        @endif

        {{-- Right: manual override, stick flow, cut log --}}
        <div class="main" @if (! $signedIn) style="flex-grow:1;" @endif>

            @if ($importWarnings)
                <div style="padding:12px 16px;border-radius:10px;background:var(--warning-bg, #FFF4D6);color:var(--text-2);font-size:12.5px;">
                    <div style="display:flex;justify-content:space-between;font-weight:700;margin-bottom:4px;">
                        <span>&#9888; Check finishes on the imported cut list</span>
                        <span wire:click="dismissImportWarnings" style="cursor:pointer;">&times;</span>
                    </div>
                    @foreach ($importWarnings as $warning)
                        <div class="mono">{{ $warning }}</div>
                    @endforeach
                </div>
            @endif

            <div class="override-bar" wire:click="openManual">
                <span style="width:28px;height:28px;border-radius:8px;background:var(--surface);display:flex;align-items:center;justify-content:center;">&#9000;</span>
                <span class="title">Manual Override</span>
                <span class="sub">&mdash; bypass the plan, send one dimension</span>
                <div style="flex-grow:1;"></div>
                <span style="font-size:16px;color:var(--faint);">&#8250;</span>
            </div>

            @if ($canDropLabel)
            <div class="override-bar" wire:click="openDropLabel">
                <span style="width:28px;height:28px;border-radius:8px;background:var(--surface);display:flex;align-items:center;justify-content:center;">&#127991;</span>
                <span class="title">Drop Label</span>
                <span class="sub">&mdash; print a drop-rack tag for a part, color and length</span>
                <div style="flex-grow:1;"></div>
                <span style="font-size:16px;color:var(--faint);">&#8250;</span>
            </div>
            @endif

            @if (! $signedIn)
                <div class="empty-state">
                    <span style="width:52px;height:52px;border-radius:14px;background:var(--surface);display:flex;align-items:center;justify-content:center;font-size:24px;">&#128274;</span>
                    <div>
                        <div class="title">Sign In For Job Cut Lists</div>
                        <p>Manual Override above works without signing in. To browse an imported job's cut list and plan sticks, sign in with your PIN.</p>
                    </div>
                    <button class="btn btn-accent" wire:click="openLogin" style="margin-top:4px;">Sign In</button>
                </div>
            @elseif (empty($activeJobIds) && ! $stick)
                <div class="empty-state">
                    <div>
                        <div class="title">Choose Your Work</div>
                        <p>Pick the job(s) and work order(s) you're cutting today.</p>
                    </div>
                    <button class="btn btn-accent" wire:click="openJobsModal" style="margin-top:4px;">Select Jobs</button>
                </div>
            @elseif (! $stick)
                <div class="empty-state" @if ($activeProfileName) style="flex-direction:row;align-items:stretch;gap:24px;padding:24px;" @endif>
                    @if ($activeProfileName)
                        <div style="flex:1 1 0;min-width:0;display:flex;align-items:center;justify-content:center;background:var(--surface);border-radius:12px;padding:12px;">
                            @if ($profilePhotoUrl)
                                <img src="{{ $profilePhotoUrl }}" alt="{{ $activeProfileName }}" style="max-width:100%;max-height:240px;object-fit:contain;">
                            @else
                                <span style="font-size:13px;color:var(--muted);">No photo for {{ $activeProfileName }}</span>
                            @endif
                        </div>
                        <div style="flex:1 1 0;min-width:0;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:14px;">
                            <div>
                                <div class="title">No Active Stick</div>
                                <p>
                                    Enter the length of the {{ $activeProfileFinish ? "{$activeProfileName} · {$activeProfileFinish}" : $activeProfileName }}
                                    stick or drop you're loading. CutFlow will pull the best combination of that profile's remaining parts out of it.
                                </p>
                            </div>
                            <button class="btn btn-accent" wire:click="openStick" style="margin-top:4px;">Enter Stick Length</button>
                        </div>
                    @elseif ($nextProfiles->isNotEmpty())
                        <div style="align-self:stretch;min-width:0;display:flex;flex-direction:column;gap:12px;">
                            <div style="display:flex;flex-direction:column;align-items:center;">
                                @if ($profileComplete && $completedProfileLabel)
                                    <div class="title">{{ $completedProfileLabel }} complete</div>
                                    <p>Select another part.</p>
                                @else
                                    <div class="title">{{ $profileComplete ? 'Profile Complete' : 'Select a Profile' }}</div>
                                    <p>Tap the next profile to cut.</p>
                                @endif
                            </div>
                            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:10px;max-height:340px;overflow-y:auto;">
                                @foreach ($nextProfiles as $p)
                                    <div wire:click="pickProfile('{{ $p->name }}', '{{ $p->finish }}')"
                                         style="cursor:pointer;min-height:150px;display:flex;flex-direction:column;align-items:center;justify-content:space-between;gap:6px;padding:10px;border-radius:12px;background:var(--surface);text-align:center;">
                                        <div style="height:90px;width:100%;display:flex;align-items:center;justify-content:center;">
                                            @if ($p->photo_url)
                                                <img src="{{ $p->photo_url }}" alt="{{ $p->name }}" style="max-width:100%;max-height:90px;object-fit:contain;">
                                            @else
                                                <span style="font-size:11px;color:var(--muted);">No photo</span>
                                            @endif
                                        </div>
                                        <div style="font-size:13.5px;font-weight:700;">{{ $p->finish ? "{$p->name} · {$p->finish}" : $p->name }}</div>
                                        <div class="mono" style="font-size:12px;color:var(--muted-2);">{{ $p->qty_remaining_total }} pcs</div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @else
                        <span style="width:52px;height:52px;border-radius:14px;background:var(--surface);display:flex;align-items:center;justify-content:center;font-size:24px;">&#128207;</span>
                        <div>
                            @if ($profileComplete && $completedProfileLabel)
                                <div class="title">{{ $completedProfileLabel }} complete</div>
                                <p>Nothing else is left to cut in the selected job(s).</p>
                            @else
                                <div class="title">No Profile Selected</div>
                                <p>Select at least one job above and pick a profile from the left to start entering sticks.</p>
                            @endif
                        </div>
                        <button class="btn btn-accent" disabled style="margin-top:4px;opacity:.45;cursor:not-allowed;">Enter Stick Length</button>
                    @endif
                </div>
            @else
                <div class="card" style="display:flex;flex-direction:column;gap:16px;">

                    <div class="stick-header">
                        <div>
                            <div class="label">ACTIVE STICK</div>
                            <div class="length mono">{{ $stick->length_label }}"</div>
                        </div>
                        <div style="display:flex;align-items:center;gap:16px;">
                            <div style="text-align:right;">
                                <div style="font-size:11px;color:var(--muted);">pieces cut</div>
                                <div class="mono" style="font-size:15px;font-weight:700;">
                                    {{ $stick->items->where('status', 'done')->count() }}/{{ $stick->items->count() }}
                                </div>
                            </div>
                            <div style="text-align:right;">
                                <div style="font-size:11px;color:var(--muted);">projected waste</div>
                                <div class="mono" style="font-size:15px;font-weight:700;color:var(--accent);">
                                    {{ number_format($stick->waste_inches, 3) }}"
                                </div>
                            </div>
                            <button class="btn btn-outline" style="padding:9px 14px;font-size:12.5px;color:var(--danger);border-color:var(--danger);"
                                    wire:click="stopStick"
                                    wire:confirm="Stop this stick? The {{ $stick->items->where('status', 'pending')->count() }} uncut piece(s) on it will go back to the cut list."
                                    @if (in_array($tigerStatus, ['positioning', 'printing']) || $awaitingSensor) disabled @endif>
                                Stop Stick
                            </button>
                        </div>
                    </div>

                    @if ($currentItem)
                        @php
                            // Busy (a move/print request is actually in flight) always
                            // wins the status pill over the red/orange/yellow/green
                            // state, since that state doesn't change mid-request.
                            $busyMap = [
                                'positioning' => ['text' => 'Positioning…', 'dot' => 'var(--accent)', 'bg' => 'var(--accent-bg)', 'color' => 'var(--accent)'],
                                'printing' => ['text' => 'Printing…', 'dot' => 'var(--accent)', 'bg' => 'var(--accent-bg)', 'color' => 'var(--accent)'],
                            ];
                            $stateMap = [
                                'red' => ['text' => $printerEnabled ? 'Needs move + label' : 'Needs move', 'dot' => 'var(--accent)', 'bg' => 'var(--accent-bg)', 'color' => 'var(--accent)'],
                                'orange' => ['text' => 'Label printed — not in position', 'dot' => 'var(--warning)', 'bg' => 'var(--warning-bg)', 'color' => 'var(--warning)'],
                                'yellow' => ['text' => 'In position — needs label', 'dot' => 'var(--caution)', 'bg' => 'var(--caution-bg)', 'color' => 'var(--caution)'],
                                'range' => ['text' => 'Outside TigerStop range', 'dot' => 'var(--muted-2)', 'bg' => 'var(--surface)', 'color' => 'var(--text-2)'],
                                'manual' => ['text' => $printerEnabled ? 'Label printed — cut by hand' : 'Outside TigerStop range — cut by hand', 'dot' => 'var(--muted-2)', 'bg' => 'var(--surface)', 'color' => 'var(--text-2)'],
                                'green' => $awaitingSensor
                                    ? ['text' => 'Ready — waiting for cut sensor…', 'dot' => 'var(--success)', 'bg' => 'var(--success-bg)', 'color' => 'var(--success)']
                                    : ['text' => 'Ready to cut', 'dot' => 'var(--success)', 'bg' => 'var(--success-bg)', 'color' => 'var(--success)'],
                            ];
                            $s = $busyMap[$tigerStatus] ?? $stateMap[$currentItemState] ?? $stateMap['red'];
                            $busy = in_array($tigerStatus, ['positioning', 'printing']);
                        @endphp
                        <div class="now-cutting @if ($currentItemState !== 'red') state-{{ $currentItemState }} @endif"
                             wire:loading.class="is-working" wire:target="moveAndPrintCurrent,moveCurrentToPosition,printCurrentLabel,confirmCutAndAdvance,skipCurrent"
                             @if ($awaitingSensor) wire:poll.1s="checkSensor" @endif>
                            <div style="display:flex;align-items:center;justify-content:space-between;">
                                <div style="display:flex;align-items:center;gap:14px;">
                                    @if ($currentItem->photo_url)
                                        <img src="{{ $currentItem->photo_url }}" alt=""
                                             wire:click="togglePartPhoto"
                                             style="width:64px;height:64px;border-radius:10px;object-fit:cover;background:var(--surface);border:1.5px solid var(--accent-border);flex-shrink:0;cursor:zoom-in;">
                                    @else
                                        <span style="width:64px;height:64px;border-radius:10px;background:var(--surface);border:1.5px solid var(--accent-border);flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:22px;color:var(--faint);">&#128247;</span>
                                    @endif
                                    <div>
                                        <div class="label" style="color: {{ $s['color'] }};">NEXT CUT</div>
                                        <div class="display" style="font-size:20px;font-weight:700;">{{ $currentItem->display_name }}{{ $currentItem->isDrop() ? ' · DROP' : '' }}</div>
                                    </div>
                                </div>
                                <span class="status-pill" style="background: {{ $s['bg'] }}; color: {{ $s['color'] }};">
                                    <span class="status-dot" style="background: {{ $s['dot'] }};"></span>
                                    {{ $s['text'] }}
                                </span>
                            </div>
                            <div class="dim">{{ number_format($currentItem->dimension_inches, 3) }}"</div>
                            {{-- Shown for as long as the request is in flight: the saw move waits on the TigerStop's
                                 acknowledgement and the print on the Zebra, so this is the "working…" signal. --}}
                            <div class="work-progress" wire:loading wire:target="moveAndPrintCurrent,moveCurrentToPosition,printCurrentLabel,confirmCutAndAdvance,skipCurrent" role="status" aria-live="polite">
                                <div class="work-progress-text">
                                    <span wire:loading wire:target="moveAndPrintCurrent">{{ $printerEnabled ? 'Moving saw and printing label — waiting for TigerStop…' : 'Moving saw — waiting for TigerStop…' }}</span>
                                    <span wire:loading wire:target="moveCurrentToPosition">Moving saw — waiting for TigerStop…</span>
                                    <span wire:loading wire:target="printCurrentLabel">Printing label…</span>
                                    <span wire:loading wire:target="confirmCutAndAdvance,skipCurrent">Recording cut — moving to the next piece…</span>
                                </div>
                                <div class="work-progress-bar"><span></span></div>
                            </div>
                            @if (! $printerEnabled)
                                <div style="font-size:12px;color:var(--muted-2);">Label printer is off &mdash; no label will print.</div>
                            @endif
                            @if ($currentItemState === 'red')
                                <button class="btn btn-accent" style="width:100%;" wire:click="moveAndPrintCurrent" @if ($busy) disabled @endif>
                                    {{ $printerEnabled ? 'Move to position and print label' : 'Move to position' }}
                                </button>
                            @elseif ($currentItemState === 'orange')
                                <button class="btn btn-warning" style="width:100%;" wire:click="moveCurrentToPosition" @if ($busy) disabled @endif>
                                    Move to position
                                </button>
                            @elseif ($currentItemState === 'yellow')
                                <button class="btn btn-caution" style="width:100%;" wire:click="printCurrentLabel" @if ($busy) disabled @endif>
                                    Print label
                                </button>
                            @elseif ($currentItemState === 'range')
                                <div style="font-size:12.5px;color:var(--text-2);">
                                    The TigerStop can't reach this length ({{ rtrim(rtrim(number_format($tigerLimitMin, 3), '0'), '.') }}&ndash;{{ rtrim(rtrim(number_format($tigerLimitMax, 3), '0'), '.') }}"). Print its label and cut it by hand, or skip it.
                                </div>
                                <div style="display:flex;gap:10px;">
                                    <button class="btn btn-accent" style="flex:1;" wire:click="printCurrentLabel" @if ($busy) disabled @endif>
                                        Print label &amp; cut by hand
                                    </button>
                                    <button class="btn btn-outline" style="flex:0 0 auto;" wire:click="skipCurrent"
                                            wire:confirm="Skip this piece? It goes back on the cut list."
                                            @if ($busy) disabled @endif>
                                        Skip
                                    </button>
                                </div>
                            @elseif ($currentItemState === 'manual')
                                <div style="display:flex;gap:10px;">
                                    <button class="btn btn-success" style="flex:1;" wire:click="confirmCutAndAdvance" @if ($busy) disabled @endif>
                                        Hand cut done
                                    </button>
                                    @if ($printerEnabled)
                                    <button class="btn btn-outline" style="flex:0 0 auto;" wire:click="printCurrentLabel" @if ($busy) disabled @endif>
                                        Reprint
                                    </button>
                                    @endif
                                    <button class="btn btn-outline" style="flex:0 0 auto;" wire:click="skipCurrent"
                                            wire:confirm="{{ $printerEnabled ? 'Skip this piece? Its label is already printed — discard it. The piece goes back on the cut list.' : 'Skip this piece? It goes back on the cut list.' }}"
                                            @if ($busy) disabled @endif>
                                        Skip
                                    </button>
                                </div>
                            @elseif ($awaitingSensor)
                                <div class="btn btn-success" style="width:100%;text-align:center;opacity:.7;">
                                    Ready to cut &mdash; waiting for cut sensor…
                                </div>
                            @else
                                <button class="btn btn-success" style="width:100%;" wire:click="confirmCutAndAdvance" @if ($busy) disabled @endif>
                                    Ready for next cut
                                </button>
                            @endif
                        </div>
                    @else
                        <div class="stick-complete">
                            <div>
                                <div style="font-size:14.5px;font-weight:700;color:var(--success);">Stick complete</div>
                                <div style="font-size:12.5px;color:var(--success);">
                                    {{ number_format($stick->waste_inches, 3) }}" left over &middot; load the next stick to keep going
                                </div>
                            </div>
                            <button class="btn btn-success" wire:click="openStick">Start Next Stick</button>
                        </div>
                    @endif

                    <div>
                        @foreach ($stick->items as $item)
                            @php
                                $done = $item->status === 'done';
                                $isCurrent = $currentItem && $currentItem->id === $item->id;
                                $dotBg = $done ? 'var(--success)' : ($isCurrent ? 'var(--accent)' : 'var(--surface)');
                            @endphp
                            <div class="item-row">
                                <div style="display:flex;align-items:center;gap:12px;">
                                    <span class="dot" style="background: {{ $dotBg }};">{{ $done ? '✓' : '' }}</span>
                                    <span style="font-size:13px;font-weight: {{ $isCurrent ? 700 : 500 }}; color: {{ $done ? 'var(--muted)' : 'var(--ink)' }};">
                                        {{ $item->display_name }}{{ $item->isDrop() ? ' · drop' : '' }}
                                    </span>
                                </div>
                                <span class="mono" style="font-size:12.5px;color:var(--muted-2);">{{ number_format($item->dimension_inches, 3) }}"</span>
                            </div>
                        @endforeach
                    </div>

                    @if ($currentItem && $currentItem->photo_url)
                        <div class="photo-lightbox @if ($partPhotoOpen) open @endif" id="photo-lightbox" wire:click="togglePartPhoto"
                             x-data x-on:keydown.escape.window="$wire.partPhotoOpen && $wire.togglePartPhoto()">
                            <img src="{{ $currentItem->photo_url }}" alt="">
                        </div>
                    @endif

                </div>
            @endif

            @if ($lastError)
                <div style="padding:12px 16px;border-radius:10px;background:var(--danger-bg);color:var(--danger);font-size:13px;font-weight:600;">
                    {{ $lastError }}
                </div>
            @endif

            <div class="card" style="flex-grow:1;min-height:0;display:flex;flex-direction:column;gap:10px;overflow-y:auto;">
                <div class="display" style="font-size:14px;font-weight:700;">Cut Log</div>
                @forelse ($log as $entry)
                    <div class="cutlog-row">
                        <div style="display:flex;align-items:center;gap:12px;">
                            <span class="mono" style="font-size:11px;color:var(--muted);width:80px;">{{ $entry->cut_at_local->format('g:i:s A') }}</span>
                            <span style="font-size:12.5px;font-weight:600;">{{ $entry->part_name }}</span>
                            <span style="font-size:11px;color:var(--muted);">{{ $entry->operator_name }}</span>
                            @if ($entry->type === 'drop')
                                <span class="badge" style="background:var(--surface);color:var(--muted-2);">DROP</span>
                            @endif
                            @if ($entry->is_recut)
                                <span class="badge" style="background:var(--danger-bg);color:var(--danger);">RECUT</span>
                            @endif
                            @if ($entry->is_reprint)
                                <span class="badge" style="background:var(--surface);color:var(--muted-2);">REPRINT</span>
                            @endif
                            @if ($entry->is_manual_cut)
                                <span class="badge" style="background:var(--surface);color:var(--muted-2);">HAND CUT</span>
                            @endif
                        </div>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <span class="mono" style="font-size:12px;color:var(--text-2);">
                                {{ number_format($entry->dimension_inches, 3) }}"
                                @if ($entry->stick_length_label) on {{ $entry->stick_length_label }}" stick @endif
                            </span>
                            @if ($printerEnabled)
                            <span wire:click="reprintEntry({{ $entry->id }})" title="Reprint label" style="cursor:pointer;display:inline-flex;align-items:center;justify-content:center;min-width:44px;min-height:44px;font-size:20px;color:var(--muted-2);">&#128424;</span>
                            @endif
                            @if ($signedIn && $entry->part_id)
                                <span wire:click="recutEntry({{ $entry->id }})" title="Flag for recut" style="cursor:pointer;display:inline-flex;align-items:center;justify-content:center;min-width:44px;min-height:44px;font-size:20px;color:var(--accent);">&#8635;</span>
                            @endif
                        </div>
                    </div>
                @empty
                    <div style="font-size:12.5px;color:var(--muted);">No cuts recorded yet this session.</div>
                @endforelse
            </div>

        </div>
    </div>

    {{-- Job picker: searchable so 20-40 active jobs stays usable. Separate
         from the keypad modal below since it's a scrollable checklist, not
         a numeric entry flow. --}}
    @if ($modal === 'jobs')
        <div class="modal-overlay" wire:keydown.window.escape="closeModal">
            <div class="modal" style="width:480px;">
                <div style="display:flex;align-items:center;justify-content:space-between;">
                    <div class="display" style="font-size:18px;font-weight:700;">{{ $pickStep === 'jobs' ? 'Which job(s) are you working on?' : 'Which work order(s)?' }}</div>
                    <div wire:click="closeModal" style="cursor:pointer;width:40px;height:40px;border-radius:10px;background:var(--surface);display:flex;align-items:center;justify-content:center;">&#10005;</div>
                </div>

                <input type="text" wire:model.live.debounce.200ms="jobSearch" placeholder="Search jobs&hellip;" autofocus
                       style="padding:12px 14px;border-radius:10px;border:1.5px solid var(--border);font-size:14px;">

                @if ($pickStep === 'orders')
                    <div style="display:flex;gap:10px;">
                        <button class="btn btn-outline" style="flex:1;font-size:12.5px;padding:10px;" wire:click="selectVisibleJobs">Select all open</button>
                        <button class="btn btn-outline" style="flex:1;font-size:12.5px;padding:10px;" wire:click="clearJobSelection">Clear selection</button>
                    </div>
                @endif

                <div wire:click="toggleShowCompletedJobs"
                     style="cursor:pointer;align-self:flex-start;display:flex;align-items:center;gap:6px;padding:5px 10px;border-radius:999px;font-size:11.5px;font-weight:600;
                            background: {{ $showCompletedJobs ? 'var(--accent-bg)' : 'var(--surface)' }};
                            color: {{ $showCompletedJobs ? 'var(--accent)' : 'var(--muted-2)' }};">
                    <span style="width:8px;height:8px;border-radius:50%;background: {{ $showCompletedJobs ? 'var(--accent)' : 'var(--muted)' }};"></span>
                    {{ $showCompletedJobs ? 'Showing completed lists (pick one at a time)' : 'Show completed lists' }}
                </div>

                <div style="max-height:340px;overflow-y:auto;display:flex;flex-direction:column;gap:6px;">
                    @if ($pickStep === 'jobs')
                        @forelse ($jobGroups as $g)
                            @php $isPicked = in_array($g->key, $pickJobKeys, true); @endphp
                            <div wire:click="togglePickJob('{{ $g->key }}')"
                                 style="cursor:pointer;display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:9px;
                                        background: {{ $isPicked ? 'var(--accent-bg)' : 'var(--surface)' }};
                                        border: 1.5px solid {{ $isPicked ? 'var(--accent-border)' : 'transparent' }};">
                                <span style="width:20px;height:20px;border-radius:6px;flex-shrink:0;display:flex;align-items:center;justify-content:center;
                                             background: {{ $isPicked ? 'var(--accent)' : 'var(--panel)' }};
                                             border: 1.5px solid {{ $isPicked ? 'var(--accent)' : 'var(--border)' }};
                                             color:#fff;font-size:12px;">{{ $isPicked ? '✓' : '' }}</span>
                                <span style="font-size:13.5px;font-weight:600;flex-grow:1;">{{ $g->title }}</span>
                                <span class="mono" style="font-size:11.5px;color:var(--muted-2);">{{ $g->open }} open WO{{ $g->open === 1 ? '' : 's' }}</span>
                            </div>
                        @empty
                            <div style="font-size:12.5px;color:var(--muted);padding:10px 2px;">
                                {{ $jobSearch !== '' ? "No jobs match \"{$jobSearch}\"." : 'No open jobs.' }}
                            </div>
                        @endforelse
                    @else
                    @forelse ($jobs as $job)
                        @php $isSelected = in_array($job->id, $activeJobIds); @endphp
                        <div wire:click="toggleJob({{ $job->id }})"
                             style="cursor:pointer;display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:9px;
                                    background: {{ $isSelected ? 'var(--accent-bg)' : 'var(--surface)' }};
                                    border: 1.5px solid {{ $isSelected ? 'var(--accent-border)' : 'transparent' }};">
                            <span style="width:20px;height:20px;border-radius:6px;flex-shrink:0;display:flex;align-items:center;justify-content:center;
                                         background: {{ $isSelected ? 'var(--accent)' : 'var(--panel)' }};
                                         border: 1.5px solid {{ $isSelected ? 'var(--accent)' : 'var(--border)' }};
                                         color:#fff;font-size:12px;">{{ $isSelected ? '✓' : '' }}</span>
                            <span style="font-size:13.5px;font-weight:600;flex-grow:1;">{{ $job->job_title }}</span>
                            @if ($job->is_completed)
                                <span class="badge done">DONE</span>
                            @endif
                            @if ($job->release_label)
                                <span class="mono" style="font-size:11.5px;font-weight:700;padding:3px 8px;border-radius:6px;background:var(--panel);border:1px solid var(--border);color:var(--muted-2);">{{ $job->release_label }}</span>
                            @endif
                        </div>
                    @empty
                        <div style="font-size:12.5px;color:var(--muted);padding:10px 2px;">
                            {{ $jobSearch !== '' ? "No jobs match \"{$jobSearch}\"." : 'No open cut lists.' }}
                            @unless ($showCompletedJobs) Use &ldquo;Show completed lists&rdquo; to find a finished one. @endunless
                        </div>
                    @endforelse
                    @endif
                </div>

                <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;">
                    @if ($pickStep === 'jobs')
                        <span style="font-size:12px;color:var(--muted);">{{ count($pickJobKeys) }} job(s) selected</span>
                        <button class="btn btn-accent" wire:click="continueToWorkOrders" @disabled(empty($pickJobKeys))>Next &rarr;</button>
                    @else
                        <button class="btn btn-outline" wire:click="backToJobs">&larr; Jobs</button>
                        <span style="flex-grow:1;font-size:12px;color:var(--muted);">{{ count($activeJobIds) }} work order(s) selected</span>
                        <button class="btn btn-accent" wire:click="finishPicking" @disabled(empty($activeJobIds))>Done</button>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- Progress: parts cut per part number for the selected lists, with projected time left. --}}
    @if ($modal === 'progress' && $progress)
        <div class="modal-overlay" wire:keydown.window.escape="closeModal">
            <div class="modal" style="width:640px;">
                <div style="display:flex;align-items:center;justify-content:space-between;">
                    <div class="display" style="font-size:18px;font-weight:700;">Cut Progress</div>
                    <div wire:click="closeModal" style="cursor:pointer;width:40px;height:40px;border-radius:10px;background:var(--surface);display:flex;align-items:center;justify-content:center;">&#10005;</div>
                </div>

                <div style="display:flex;gap:10px;flex-wrap:wrap;">
                    @foreach ([
                        ['Cut', number_format($progress['summary']['done_cuts']).' / '.number_format($progress['summary']['total_cuts']).' ('.number_format($progress['summary']['percent'], 1).'%)'],
                        ['Est. time left', \App\Services\CutFlow\CutListProgress::duration($progress['summary']['remaining_seconds'])],
                    ] as [$label, $value])
                        <div style="flex:1;min-width:150px;padding:10px 12px;border-radius:9px;background:var(--surface);">
                            <div style="font-size:11px;color:var(--muted);font-weight:600;">{{ strtoupper($label) }}</div>
                            <div class="display" style="font-size:18px;font-weight:700;">{{ $value }}</div>
                        </div>
                    @endforeach
                </div>
                <div style="font-size:11.5px;color:var(--muted);">
                    @if ($progress['summary']['seconds_per_cut'])
                        Pace {{ round($progress['summary']['seconds_per_cut']) }} s/cut, from {{ $progress['summary']['pace_source'] }} (breaks over 5 min ignored).
                    @else
                        No cutting history yet, so no time estimate.
                    @endif
                </div>

                <div style="max-height:380px;overflow-y:auto;display:flex;flex-direction:column;gap:8px;">
                    @foreach ($progress['by_part'] as $row)
                        <div>
                            <div style="display:flex;justify-content:space-between;gap:8px;font-size:13px;">
                                <span style="font-weight:600;">{{ $row['part_number'] }}@if ($row['finish']) <span style="color:var(--muted);">· {{ $row['finish'] }}</span>@endif</span>
                                <span class="mono" style="color:var(--muted-2);">{{ $row['done_cuts'] }}/{{ $row['total_cuts'] }} · {{ number_format($row['percent'], 0) }}%@if ($row['remaining_cuts'] > 0) · {{ \App\Services\CutFlow\CutListProgress::duration($row['remaining_seconds']) }}@endif</span>
                            </div>
                            <div style="height:10px;border-radius:5px;background:var(--surface);overflow:hidden;">
                                <div style="height:100%;width:{{ $row['percent'] }}%;background:{{ $row['remaining_cuts'] === 0 ? 'var(--success, #2f9e44)' : 'var(--accent)' }};"></div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div style="display:flex;justify-content:flex-end;">
                    <button class="btn btn-accent" wire:click="closeModal">Done</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Recut picker: large tap rows for every already-cut piece, including ones hidden from the cut list. --}}
    @if ($modal === 'recut')
        <div class="modal-overlay" wire:keydown.window.escape="closeModal">
            <div class="modal" style="width:620px;">
                <div style="display:flex;align-items:center;justify-content:space-between;">
                    <div>
                        <div class="display" style="font-size:18px;font-weight:700;">Recut a piece</div>
                        <div style="font-size:12.5px;color:var(--muted);">Tap a piece to send one back to be cut again</div>
                    </div>
                    <div wire:click="closeModal" style="cursor:pointer;width:48px;height:48px;border-radius:10px;background:var(--surface);display:flex;align-items:center;justify-content:center;">&#10005;</div>
                </div>
                <div style="max-height:480px;overflow-y:auto;display:flex;flex-direction:column;gap:8px;">
                    @forelse ($recutGroups as $group)
                        @php $first = $group->first(); @endphp
                        <div style="font-size:12px;font-weight:700;color:var(--muted-2);padding:8px 2px 0;">{{ $first->finish ? "{$first->name} · {$first->finish}" : $first->name }}</div>
                        @foreach ($group as $part)
                            <div wire:click="recutPart({{ $part->id }})"
                                 style="cursor:pointer;min-height:64px;display:flex;align-items:center;gap:14px;padding:10px 16px;border-radius:12px;background:var(--surface);">
                                <span class="mono" style="font-size:18px;font-weight:700;min-width:96px;">{{ number_format($part->dimension_inches, 3) }}"</span>
                                <span style="flex-grow:1;font-size:13px;color:var(--muted-2);">{{ $part->phase }} {{ $part->description }}</span>
                                <span class="mono" style="font-size:12.5px;color:var(--muted);">{{ $part->qty_original - $part->qty_remaining }} cut / {{ $part->qty_original }}</span>
                                <span style="min-width:48px;min-height:48px;display:flex;align-items:center;justify-content:center;border-radius:10px;background:var(--accent-bg);color:var(--accent);font-size:22px;">&#8635;</span>
                            </div>
                        @endforeach
                    @empty
                        <div style="font-size:13px;color:var(--muted);padding:16px 2px;">Nothing has been cut yet on the selected lists.</div>
                    @endforelse
                </div>
                <div style="display:flex;justify-content:flex-end;">
                    <button class="btn btn-accent" wire:click="closeModal" style="min-height:48px;">Done</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Drop Label: one-off drop-rack tag from part number + color + length. --}}
    @if ($modal === 'droplabel' && $canDropLabel)
        <div class="modal-overlay" wire:keydown.window.escape="closeModal">
            <div class="modal" style="width:480px;">
                <div style="display:flex;align-items:center;justify-content:space-between;">
                    <div>
                        <div class="display" style="font-size:18px;font-weight:700;">Drop Label</div>
                        <div style="font-size:12px;color:var(--muted);">Only parts with a drop rack set up. Tag shows the length rounded down to the nearest {{ \App\Services\CutFlow\DropPlanner::TAG_STEP }}".</div>
                    </div>
                    <div wire:click="closeModal" style="cursor:pointer;width:40px;height:40px;border-radius:10px;background:var(--surface);display:flex;align-items:center;justify-content:center;">&#10005;</div>
                </div>

                <input type="text" wire:model.live.debounce.250ms="dropPart" placeholder="Part number" autofocus autocomplete="off" autocapitalize="characters"
                       style="padding:12px 14px;border-radius:10px;border:1.5px solid var(--border);font-size:16px;">

                <div style="display:flex;gap:8px;flex-wrap:wrap;min-height:48px;align-items:center;">
                    @forelse ($dropFinishOptions as $code => $label)
                        <button type="button" wire:click="$set('dropFinish', '{{ $code }}')"
                                class="btn {{ $dropFinish === $code ? 'btn-accent' : 'btn-outline' }}" style="min-height:48px;">{{ $code }} &middot; {{ $label }}</button>
                    @empty
                        <span style="font-size:13px;color:var(--muted);">{{ trim($dropPart) === '' ? 'Enter a part number to choose a color.' : 'No drop-rack part with that number.' }}</span>
                    @endforelse
                </div>

                <input type="text" wire:model="dropLength" wire:keydown.enter="printManualDropLabel" placeholder='Length in inches (e.g. 37 1/2)' autocomplete="off"
                       style="padding:12px 14px;border-radius:10px;border:1.5px solid var(--border);font-size:16px;">

                @if ($dropError)
                    <div style="font-size:13px;color:var(--danger, #b3261e);">{{ $dropError }}</div>
                @endif

                <div style="display:flex;gap:10px;">
                    <button class="btn btn-outline" style="flex:1;min-height:48px;" wire:click="closeModal">Cancel</button>
                    <button class="btn btn-accent" style="flex:1.4;min-height:48px;" wire:click="printManualDropLabel" wire:loading.attr="disabled" wire:target="printManualDropLabel">Print Label</button>
                </div>
            </div>
        </div>
    @endif

    {{-- Shared modal: operator login, manual override entry, or new stick length entry --}}
    @if ($modal && ! in_array($modal, ['jobs', 'recut', 'progress', 'droplabel'], true))
        <div class="modal-overlay"
             wire:keydown.window.enter="confirmModal"
             wire:keydown.window.escape="closeModal"
             wire:keydown.window.backspace.prevent="backspace"
             wire:keydown.window.space.prevent="tapSpace"
             wire:keydown.window="handleKeydown($event.key)">
            <div class="modal">
                <div style="display:flex;align-items:center;justify-content:space-between;">
                    <div>
                        <div class="display" style="font-size:18px;font-weight:700;">
                            @if ($modal === 'login') Sign In
                            @elseif ($modal === 'stick') New Stick
                            @else Manual Override
                            @endif
                        </div>
                        <div style="font-size:12px;color:var(--muted);">
                            @if ($modal === 'login')
                                Enter your PIN &mdash; you'll be added alongside anyone already signed in
                            @elseif ($modal === 'stick')
                                Enter the stick or drop length you're loading &mdash; {{ $activeProfileFinish ? "{$activeProfileName} · {$activeProfileFinish}" : $activeProfileName }}
                            @else
                                Enter a dimension and send it directly to the stop
                            @endif
                        </div>
                    </div>
                    <div wire:click="closeModal" style="cursor:pointer;width:40px;height:40px;border-radius:10px;background:var(--surface);display:flex;align-items:center;justify-content:center;">&#10005;</div>
                </div>

                <div class="modal-display">
                    <span class="val" style="color: {{ $keypadValue === '' ? 'var(--faint)' : 'var(--ink)' }};">
                        @if ($modal === 'login')
                            {{ $keypadValue === '' ? '····' : str_repeat('•', strlen($keypadValue)) }}
                        @else
                            {{ $keypadValue === '' ? '0' : $keypadValue }}"
                        @endif
                    </span>
                    <div wire:click="clearDisplay" style="cursor:pointer;font-size:12.5px;font-weight:600;color:var(--accent);">Clear</div>
                </div>

                @if ($modal === 'login' && $loginError)
                    <div style="font-size:12.5px;font-weight:600;color:var(--danger);">{{ $loginError }}</div>
                @endif

                @if ($modal === 'stick' && $stickError)
                    <div style="font-size:12.5px;font-weight:600;color:var(--danger);">{{ $stickError }}</div>
                @endif

                @if ($modal === 'stick')
                    <div>
                        <div style="font-size:10.5px;letter-spacing:.08em;color:var(--muted);font-weight:600;margin-bottom:8px;">QUICK LENGTHS</div>
                        <div class="chip-row">
                            @foreach (['288', '252', '144', '120'] as $len)
                                <div class="chip" wire:click="setKeypadValue('{{ $len }}')">{{ $len }}"</div>
                            @endforeach
                        </div>
                    </div>
                @elseif ($modal !== 'login')
                    <div>
                        <div style="font-size:10.5px;letter-spacing:.08em;color:var(--muted);font-weight:600;margin-bottom:8px;">QUICK FRACTIONS</div>
                        <div class="chip-row">
                            @foreach (['1/8', '1/4', '3/8', '1/2', '5/8', '3/4', '7/8'] as $frac)
                                <div class="chip" wire:click="tapFraction('{{ $frac }}')">{{ $frac }}</div>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="keypad">
                    @foreach (['7','8','9','4','5','6','1','2','3'] as $d)
                        <div class="key" wire:click="tapDigit('{{ $d }}')">{{ $d }}</div>
                    @endforeach
                    @if ($modal === 'login')
                        <div class="key" style="visibility:hidden;">.</div>
                        <div class="key" wire:click="tapDigit('0')">0</div>
                        <div class="key" wire:click="backspace">&#9003;</div>
                    @else
                        <div class="key" wire:click="tapDecimal">.</div>
                        <div class="key" wire:click="tapDigit('0')">0</div>
                        <div class="key" wire:click="tapSlash">/</div>
                        <div class="key" wire:click="backspace" style="grid-column: span 3;">&#9003;</div>
                    @endif
                </div>

                @unless ($modal === 'login')
                    <div class="space-key" wire:click="tapSpace">SPACE</div>
                @endunless

                <div style="display:flex;gap:12px;">
                    @if ($modal === 'login')
                        <button class="btn btn-accent" style="flex:1;" wire:click="confirmModal">Sign In &rarr;</button>
                    @else
                        <button class="btn btn-outline" style="flex:1;" wire:click="closeModal">Cancel</button>
                        <button class="btn btn-accent" style="flex:1.4;" wire:click="confirmModal" wire:loading.attr="disabled" wire:target="confirmModal">
                            {{ $modal === 'stick' ? 'Build Cut Plan →' : 'Go →' }}
                        </button>
                    @endif
                </div>

                @if ($modal === 'manual')
                    <div class="work-progress" wire:loading wire:target="confirmModal" role="status" aria-live="polite">
                        <div class="work-progress-text">Moving saw &mdash; waiting for TigerStop&hellip;</div>
                        <div class="work-progress-bar"><span></span></div>
                    </div>
                @endif
            </div>
        </div>
    @endif

    {{-- Cut-start toast: a preview of the label about to print, shown
         bottom-right (see Dashboard::announceCutStarted() /
         resources/css/cutflow.css .cut-toast*). Settings-gated. --}}
    <div class="cut-toast-stack" id="cut-toast-stack"></div>

    <style>
        .now-cutting.is-working .btn { pointer-events: none; opacity: .55; }
        .work-progress { display: flex; flex-direction: column; gap: 8px; }
        .work-progress-text { font-size: 13px; font-weight: 600; color: var(--accent); }
        .work-progress-bar { position: relative; height: 6px; border-radius: 3px; background: var(--surface); overflow: hidden; }
        .work-progress-bar span { position: absolute; top: 0; bottom: 0; width: 40%; border-radius: 3px; background: var(--accent); animation: work-progress-slide 1.1s ease-in-out infinite; }
        @keyframes work-progress-slide { 0% { left: -40%; } 100% { left: 100%; } }
        @media (prefers-reduced-motion: reduce) { .work-progress-bar span { animation: none; left: 0; width: 100%; opacity: .5; } }
    </style>

    <script>
        document.addEventListener('livewire:init', () => {
            Livewire.on('cut-started', (event) => {
                const label = event.label || {};
                const stack = document.getElementById('cut-toast-stack');
                if (! stack) return;

                const toast = document.createElement('div');
                toast.className = 'cut-toast';

                const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (c) => ({
                    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
                }[c]));

                const sizeLine = label.elevation
                    ? `<span class="elevation">${escapeHtml(label.elevation)}</span>${escapeHtml(label.size)}"`
                    : `${escapeHtml(label.size)}"`;

                if (label.kind === 'drop' || label.kind === 'scrap') {
                    // Mirrors the printed drop tag: profile photo, SKU, length.
                    const photo = label.photoUrl
                        ? `<img src="${escapeHtml(label.photoUrl)}" alt="" style="width:64px;height:64px;object-fit:contain;border:1.5px solid #E4DFD5;border-radius:4px;flex-shrink:0;">`
                        : '<span style="width:64px;height:64px;border:1.5px solid #E4DFD5;border-radius:4px;flex-shrink:0;"></span>';

                    toast.innerHTML = `
                        <div class="cut-toast-eyebrow"><span class="dot"></span> ${label.kind === 'scrap' ? 'SCRAP' : 'DROP'} &mdash; LABEL PREVIEW</div>
                        <div class="cut-toast-label" style="justify-content:flex-start;gap:12px;">
                            ${photo}
                            <div class="text">
                                <div class="part">${escapeHtml(label.sku)}</div>
                                <div class="size-line">${escapeHtml(label.size)}${label.kind === 'scrap' ? '' : '"'}</div>
                                ${label.detail ? `<div class="use">${escapeHtml(label.detail)}</div>` : ''}
                            </div>
                        </div>
                    `;
                    stack.appendChild(toast);
                    setTimeout(() => {
                        toast.classList.add('leaving');
                        setTimeout(() => toast.remove(), 200);
                    }, 6000);

                    return;
                }

                toast.innerHTML = `
                    <div class="cut-toast-eyebrow"><span class="dot"></span> CUT STARTED &mdash; LABEL PREVIEW</div>
                    <div class="cut-toast-label">
                        <div class="text">
                            <div>
                                ${label.job ? `<div class="job">${escapeHtml(label.job)}</div>` : ''}
                                ${label.part ? `<div class="part">${escapeHtml(label.part)}</div>` : ''}
                                ${label.partUse ? `<div class="use">${escapeHtml(label.partUse)}</div>` : ''}
                            </div>
                            <div class="size-line">${sizeLine}</div>
                        </div>
                        <div class="cut-toast-qr">${label.qrSvg || ''}</div>
                    </div>
                `;

                stack.appendChild(toast);

                setTimeout(() => {
                    toast.classList.add('leaving');
                    setTimeout(() => toast.remove(), 200);
                }, 6000);
            });
        });
    </script>
</div>
