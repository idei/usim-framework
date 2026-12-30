@php
    $version = $version ?? '5.2.0';
@endphp
<div style="text-align: left; line-height: 1.6; display: flex; flex-direction: column; gap: 0.9rem; padding: 0.25rem 0.5rem;">
    <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 0.5rem; margin-bottom: 0.25rem;">
        <span style="display: inline-block; padding: 0.2rem 0.65rem; border-radius: 999px; font-size: 0.8rem; font-weight: 600; background: rgba(16, 217, 168, 0.14); border: 1px solid rgba(16, 217, 168, 0.35);">
            {{ t('screens.about.version_badge', ['version' => $version]) }}
        </span>
        <span style="display: inline-block; padding: 0.2rem 0.65rem; border-radius: 999px; font-size: 0.8rem; opacity: 0.85; border: 1px solid currentColor;">
            {{ t('screens.about.stack_badge') }}
        </span>
    </div>

    <p style="margin: 0;">
        {!! t('screens.about.intro') !!}
    </p>

    <p style="margin: 0;">
        {!! t('screens.about.highlights') !!}
    </p>

    <p style="margin: 0;">
        {!! t('screens.about.institution') !!}
    </p>

    <p style="margin: 0; font-size: 0.88rem; opacity: 0.82;">
        {!! t('screens.about.license') !!}
    </p>
</div>
