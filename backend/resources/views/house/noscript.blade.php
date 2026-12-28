{{-- What a window without the program shows: whose house it is, and what is missing, in both languages. The colours are those of the stylesheet, which is there without it. --}}
<noscript>
    <div style="display: grid; align-content: center; justify-items: start; gap: 24px; box-sizing: border-box; width: min(100%, 34rem); min-height: 100vh; margin-inline: auto; padding: 32px; font: 400 17px/1.6 var(--face); color: var(--text)">
        <span style="display: block; width: 40px" aria-hidden="true">@include('house.mark')</span>
        <p style="margin: 0" lang="ar" dir="rtl">{{ $ar }}</p>
        <p style="margin: 0; font-size: 15px; color: var(--text-2)" lang="en" dir="ltr">{{ $en }}</p>
    </div>
</noscript>
