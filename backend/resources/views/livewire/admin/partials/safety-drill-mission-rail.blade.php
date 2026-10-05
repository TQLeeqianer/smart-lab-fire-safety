<section class="cc-drill-mission" data-drill-mission-rail aria-labelledby="drill-mission-title">
    <header>
        <div>
            <small>Drill Director</small>
            <h3 id="drill-mission-title">Mission tasks</h3>
        </div>
        <strong>{{ $drillPresentation['progress']['terminal'] }} / {{ $drillPresentation['progress']['required'] }} required</strong>
    </header>
    <div class="cc-drill-progress" role="progressbar" aria-label="Required drill tasks completed" aria-valuemin="0" aria-valuemax="{{ $drillPresentation['progress']['required'] }}" aria-valuenow="{{ $drillPresentation['progress']['terminal'] }}">
        <span style="width:{{ $drillPresentation['progress']['required'] ? ($drillPresentation['progress']['terminal'] / $drillPresentation['progress']['required']) * 100 : 0 }}%"></span>
    </div>
    <p>{{ $drillPresentation['unresolved_count'] }} unresolved &bull; {{ $drillPresentation['responders'] ? implode(', ', $drillPresentation['responders']) : 'No responder assigned' }}</p>
    <ol>
        @foreach($drillPresentation['tasks'] as $task)
            <li>
                <details>
                    <summary>
                        <span>{{ str_pad((string) $task['sequence'], 2, '0', STR_PAD_LEFT) }}</span>
                        <strong>{{ $task['title'] }}</strong>
                        <em data-task-status="{{ $task['status'] }}">{{ $task['status'] }}</em>
                    </summary>
                    <div>
                        <p>{{ $task['safety_note'] ?: 'Follow the approved simulation procedure from a safe location.' }}</p>
                        <dl>
                            <dt>Responder</dt><dd>{{ $task['assignee'] ?: 'Unassigned' }}</dd>
                            <dt>Required</dt><dd>{{ $task['required'] ? 'Yes' : 'No' }}</dd>
                            @if($task['outcome_note'])<dt>Outcome</dt><dd>{{ $task['outcome_note'] }}</dd>@endif
                        </dl>
                    </div>
                </details>
            </li>
        @endforeach
    </ol>
</section>
