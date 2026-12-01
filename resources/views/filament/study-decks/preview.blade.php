<x-filament-panels::page>
    <div style="display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));">
        @forelse ($deck->cards as $card)
            <div style="border: 1px solid rgba(148, 163, 184, 0.35); border-radius: 0.75rem; padding: 1rem; display: flex; flex-direction: column; gap: 0.5rem;">
                <div style="display: flex; align-items: center; justify-content: space-between; font-size: 0.75rem; text-transform: uppercase; letter-spacing: 0.04em; opacity: 0.65;">
                    <span>{{ $card->type->label() }}</span>
                    <span>#{{ $card->position + 1 }}</span>
                </div>

                <p style="margin: 0; font-weight: 600;">{{ $card->promptText() }}</p>

                @if ($card->type->value === 'cloze')
                    <p style="margin: 0; font-size: 0.9rem; opacity: 0.85;">Answer: {{ $card->answerText() }}</p>
                @elseif (filled($card->back))
                    <p style="margin: 0; font-size: 0.9rem; opacity: 0.85;">{{ $card->back }}</p>
                @endif

                @if (filled($card->options))
                    <ul style="margin: 0; padding-left: 1.1rem; font-size: 0.9rem;">
                        @foreach ($card->options as $option)
                            <li @if ($option['is_correct'] ?? false) style="font-weight: 600;" @endif>
                                {{ $option['label'] ?? '' }}. {{ $option['text'] ?? '' }}
                                @if ($option['is_correct'] ?? false) ✓ @endif
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if (filled($card->answer_text))
                    <p style="margin: 0; font-size: 0.8rem; opacity: 0.7;">Answer: {{ $card->answer_text }}</p>
                @endif
            </div>
        @empty
            <p>This deck has no cards yet.</p>
        @endforelse
    </div>
</x-filament-panels::page>
