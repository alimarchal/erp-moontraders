{{--
    Settings -> Day-end run -> Help (/settings/day-end/help). Urdu, right-to-left guide to the nightly
    day-end jobs: what runs, how to run a job by hand, who may press which button, and what to set up
    on the server. Static page: no data is read. Screenshots live in public/icons-images/day-end-help.
--}}
@php
    // the file time is added so a browser never keeps showing an older screenshot under the same name
    $shot = fn (string $file) => asset('icons-images/day-end-help/'.$file.'.jpg').'?v='.(@filemtime(public_path('icons-images/day-end-help/'.$file.'.jpg')) ?: 1);
    $sections = [
        'what' => 'یہ کیا ہے', 'where' => 'کہاں ملتا ہے', 'status' => 'اوپر کے چار کارڈ', 'steps' => 'رات کے سٹیپ', 'repairs' => 'سیٹلمنٹ کی مرمت: فرق آئے تو کیا کریں',
        'settings' => 'وقت اور سیٹنگ', 'run-all' => 'پورا ڈے اینڈ ابھی چلانا', 'run-now' => 'ایک کام ابھی چلانا (دن اور تاریخیں)',
        'add' => 'کمپنی کا اپنا سٹیپ', 'own-time' => 'اپنے وقت والے کام', 'history' => 'ہسٹری اور آؤٹ پٹ',
        'access' => 'اجازتیں اور کمپنیاں', 'safety' => 'حفاظت: ٹرانزیکشن، لاک، چھوٹا ہوا وقت', 'bugs' => 'پرانے نظام کی خرابیاں اور حل',
        'mobile' => 'موبائل پر', 'server' => 'سرور پر ایک بار کا کام', 'faq' => 'عام سوالات',
    ];
@endphp
<!DOCTYPE html>
<html lang="ur" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>ڈے اینڈ رن — استعمال کی رہنمائی</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Nastaliq+Urdu:wght@400;600&family=Noto+Naskh+Arabic:wght@400;600;700&display=swap" rel="stylesheet">
    <style>
        :root { --navy: #1e2a5a; --line: #e2e8f0; --soft: #f8fafc; --text: #0f172a; --muted: #475569; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f1f5f9; color: var(--text); font-family: 'Noto Naskh Arabic', 'Noto Nastaliq Urdu', 'Jameel Noori Nastaleeq', Tahoma, serif; font-size: 18px; line-height: 2; }
        .bar { position: sticky; top: 0; z-index: 5; display: flex; gap: 10px; justify-content: space-between; align-items: center; padding: 10px 24px; background: #fff; border-bottom: 1px solid var(--line); }
        .bar h1 { margin: 0; font-family: 'Noto Nastaliq Urdu', 'Noto Naskh Arabic', serif; font-size: 22px; color: var(--navy); }
        .btn { display: inline-flex; align-items: center; gap: 6px; padding: 6px 18px; border: 1px solid var(--navy); border-radius: 8px; background: var(--navy); color: #fff; font: inherit; font-size: 16px; cursor: pointer; text-decoration: none; }
        .btn.light { background: #fff; color: var(--navy); }
        .layout { max-width: 1180px; margin: 24px auto; padding: 0 16px 48px; display: grid; grid-template-columns: 250px 1fr; gap: 18px; align-items: start; }
        nav.toc { position: sticky; top: 76px; background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 12px 16px; font-size: 16px; }
        nav.toc ol { margin: 4px 0 0; padding-inline-start: 22px; }
        nav.toc a { color: var(--navy); text-decoration: none; }
        nav.toc a:hover { text-decoration: underline; }
        section { background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 18px 24px; margin-bottom: 18px; scroll-margin-top: 76px; }
        h2 { margin: 0 0 8px; font-size: 22px; color: var(--navy); font-family: 'Noto Nastaliq Urdu', 'Noto Naskh Arabic', serif; line-height: 2.2; }
        h3 { margin: 10px 0 4px; font-size: 19px; color: var(--navy); }
        p { margin: 6px 0; }
        ol, ul { margin: 6px 0; padding-inline-start: 26px; }
        li { margin: 4px 0; }
        .note { background: #fffbeb; border: 1px solid #fcd34d; border-radius: 10px; padding: 8px 14px; margin: 10px 0; font-size: 17px; }
        .tip { background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 10px; padding: 8px 14px; margin: 10px 0; font-size: 17px; }
        .warn { background: #fef2f2; border: 1px solid #fecaca; border-radius: 10px; padding: 8px 14px; margin: 10px 0; font-size: 17px; }
        .shots { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 12px; }
        figure { margin: 12px 0; }
        figure img { width: 100%; height: auto; border: 1px solid var(--line); border-radius: 10px; display: block; }
        figure.phone img { max-width: 300px; margin: 0 auto; }
        figcaption { margin-top: 4px; font-size: 15px; color: var(--muted); text-align: center; }
        table { width: 100%; border-collapse: collapse; font-size: 16px; line-height: 1.9; margin: 8px 0; }
        th, td { border: 1px solid var(--line); padding: 6px 10px; text-align: right; vertical-align: top; }
        th { background: var(--soft); }
        .en { direction: ltr; unicode-bidi: isolate; font-family: Inter, Arial, sans-serif; font-size: 0.85em; background: #eef2ff; border-radius: 6px; padding: 0 6px; white-space: nowrap; }
        pre { direction: ltr; text-align: left; background: #0f172a; color: #e2e8f0; border-radius: 10px; padding: 10px 14px; font-size: 14px; line-height: 1.6; overflow-x: auto; }
        .flow { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin: 10px 0; font-size: 16px; }
        .flow .step { background: #eef2ff; border: 1px solid #c7d2fe; border-radius: 8px; padding: 2px 10px; }
        .flow .arrow { color: var(--muted); }
        .badge { display: inline-block; padding: 0 12px; border-radius: 999px; font-size: 15px; }
        .b-ok { background: #dcfce7; color: #166534; } .b-no { background: #fee2e2; color: #991b1b; } .b-run { background: #dbeafe; color: #1e40af; } .b-skip { background: #f1f5f9; color: #475569; } .b-wait { background: #fef3c7; color: #92400e; }
        @media (max-width: 860px) { .layout { grid-template-columns: 1fr; } nav.toc { position: static; } .bar { padding: 8px 12px; } .bar h1 { font-size: 18px; } section { padding: 14px 14px; } }
        @media print { .bar .btn, nav.toc { display: none; } .layout { display: block; } body { background: #fff; font-size: 15px; } section { break-inside: avoid; border-color: #cbd5e1; } .bar { position: static; } }
    </style>
</head>
<body>
    <div class="bar">
        <h1>ڈے اینڈ رن — استعمال کی رہنمائی</h1>
        <div style="display:flex; gap:8px">
            <button type="button" class="btn" onclick="window.print()">🖨 پرنٹ کریں</button>
            <a class="btn light" href="{{ route('settings.day-end.index') }}">واپس</a>
        </div>
    </div>

    <div class="layout">
        <nav class="toc" aria-label="فہرست">
            <b>فہرست</b>
            <ol>
                @foreach ($sections as $id => $title)<li><a href="#{{ $id }}">{{ $title }}</a></li>@endforeach
            </ol>
        </nav>

        <main>
            <section id="what">
                <h2>یہ کیا ہے؟</h2>
                <p>ہر رات دکان بند ہونے کے بعد سسٹم خود کچھ کام کرتا ہے: ڈیٹا بیس کا بیک اپ، آج کے اسٹاک کی تصویر، پچھلے دنوں کی اسٹاک ہسٹری دوبارہ بنانا، اور اسٹاک، جی آر این اور جنرل لیجر کی جانچ۔ اسے <b>ڈے اینڈ</b> کہتے ہیں۔ پہلے یہ سب کوڈ میں لکھے مقررہ وقتوں پر چلتا تھا اور کسی کو نظر نہیں آتا تھا کہ چلا یا نہیں۔</p>
                <p>اب یہ سب <span class="en">Settings → Day-end run</span> میں ہے: وقت، ترتیب، ہر کام کی سیٹنگ، ہر رن کا نتیجہ اور آؤٹ پٹ، اور کسی بھی کام کو <b>ابھی</b> چلانے کا بٹن (مثلاً جب کل کی سیٹلمنٹ آج پوسٹ ہوئی ہو)۔</p>
                <div class="flow">
                    <span class="step">بیک اپ</span><span class="arrow">←</span>
                    <span class="step">پرانے بیک اپ ہٹانا</span><span class="arrow">←</span>
                    <span class="step">آج کے اسٹاک کی تصویر</span><span class="arrow">←</span>
                    <span class="step">اسٹاک کی تاریخ دوبارہ بنانا</span><span class="arrow">←</span>
                    <span class="step">چار جگہوں پر اسٹاک کی جانچ</span><span class="arrow">←</span>
                    <span class="step">جی آر این قیمت کی جانچ</span><span class="arrow">←</span>
                    <span class="step">اسٹاک بمقابلہ لیجر</span>
                </div>
                <div class="tip">یہ سٹیپ <b>ایک کے بعد ایک</b> چلتے ہیں، الگ الگ گھڑی کے وقت پر نہیں۔ پچھلا ختم ہو تو اگلا شروع ہوتا ہے، اس لیے ایک سست کام دوسرے پر نہیں چڑھتا۔</div>
            </section>

            <section id="where">
                <h2>کہاں ملتا ہے — <span class="en">/settings/day-end</span></h2>
                <p><span class="en">Settings</span> کھولیں اور <span class="en">Day-end run</span> دبائیں۔ یہ صرف اسی کو نظر آتا ہے جسے اجازت دی گئی ہو؛ شروع میں صرف سپر ایڈمن کو۔ صفحے کے اوپر <span class="en">Help (Urdu)</span> سے یہی رہنمائی کھلتی ہے۔</p>
                <div class="shots">
                    <figure><img src="{{ $shot('01-settings-day-end-entry') }}" alt="سیٹنگز میں ڈے اینڈ رن" loading="lazy"><figcaption><span class="en">Settings</span> میں <span class="en">Day-end run</span></figcaption></figure>
                    <figure><img src="{{ $shot('02-page-overview') }}" alt="پورا صفحہ" loading="lazy"><figcaption>پورا صفحہ: کارڈ، رات کے سٹیپ، اپنے وقت والے کام، ہسٹری</figcaption></figure>
                </div>
            </section>

            <section id="status">
                <h2>اوپر کے چار کارڈ</h2>
                <table>
                    <tr><th>کارڈ</th><th>مطلب</th></tr>
                    <tr><td><span class="en">Scheduler</span></td><td>سرور کا شیڈولر ہر منٹ دل کی دھڑکن لکھتا ہے۔ <span class="badge b-ok">running</span> مطلب پچھلے چند منٹ میں چلا۔ <span class="badge b-no">not running</span> مطلب سرور پر کرون نہیں لگا یا بند ہے: رات کو کچھ نہیں چلے گا۔ کارڈ پر لگانے والی کرون لائن بھی لکھی ہوتی ہے۔</td></tr>
                    <tr><td><span class="en">Next day-end run</span></td><td>اگلا ڈے اینڈ کب چلے گا، یا <span class="en">Switched off</span>۔</td></tr>
                    <tr><td><span class="en">Last nightly run</span></td><td>پچھلی رات کتنے سٹیپ کامیاب، کتنے ناکام، اور کتنی دیر لگی۔</td></tr>
                    <tr><td><span class="en">Alerts emailed to</span></td><td>بیک اپ یا جانچ ناکام ہو تو ای میل کس پتے پر جاتی ہے۔ اگر <span class="en">hello@example.com</span> لکھا ہو تو سرور پر اصل پتہ لگانا باقی ہے (نیچے دیکھیں)۔</td></tr>
                </table>
                <figure><img src="{{ $shot('03-status-cards') }}" alt="کارڈ" loading="lazy"><figcaption>چار کارڈ</figcaption></figure>
            </section>

            <section id="steps">
                <h2>رات کے سٹیپ — کون سا کام کیا کرتا ہے</h2>
                <table>
                    <tr><th>#</th><th>سٹیپ</th><th>کیا کرتا ہے</th><th>ڈیٹا بدلتا ہے؟</th><th>ایک کمپنی کے لیے؟</th></tr>
                    <tr><td>۱</td><td>ڈیٹا بیس کا بیک اپ <span class="en">backup:run --only-db</span></td><td>ڈیٹا بیس کی فائل بنا کر بیک اپ ڈسک پر رکھتا ہے۔</td><td>نہیں</td><td>نہیں</td></tr>
                    <tr><td>۲</td><td>پرانے بیک اپ ہٹانا <span class="en">backup:clean</span></td><td>پرانے بیک اپ قاعدے کے مطابق ہٹاتا ہے تاکہ ڈسک نہ بھرے۔ (پہلے یہ کبھی نہیں چلتا تھا۔)</td><td>نہیں</td><td>نہیں</td></tr>
                    <tr><td>۳</td><td>سیٹلمنٹ ریورسل کو اصل تاریخ پر لانا <span class="en">sales-settlement:redate-reversals</span></td><td>واپس کی گئی سیٹلمنٹ کا ریورسل اسی تاریخ پر لاتا ہے جس کی پوسٹنگ وہ ختم کرتا ہے، تاکہ وہ دن کیش رجسٹر اور لیجر میں دو بار نہ گنا جائے۔ <a href="#repairs">تفصیل</a></td><td>ہاں</td><td>نہیں</td></tr>
                    <tr><td>۴</td><td>سیٹلمنٹ جرنل کو سیٹلمنٹ کی تاریخ پر لانا <span class="en">sales-settlement:align-journal-date</span></td><td>پوسٹ کے بعد سیٹلمنٹ کی تاریخ درست کی گئی ہو تو اس کا جرنل، اسٹاک اور کسٹمر لائنیں بھی اسی تاریخ پر لاتا ہے، تاکہ اس دن کا کیش لیجر میں اسی دن ہو۔ <a href="#repairs">تفصیل</a></td><td>ہاں</td><td>نہیں</td></tr>
                    <tr><td>۵</td><td>آج کے اسٹاک کی تصویر <span class="en">inventory:snapshot</span></td><td>آج رات کا ہر پروڈکٹ کا اسٹاک اور قیمت محفوظ کرتا ہے۔</td><td>ہاں</td><td>نہیں</td></tr>
                    <tr><td>۶</td><td>اسٹاک کی تاریخ دوبارہ بنانا <span class="en">inventory:snapshots:rebuild</span></td><td>پچھلے <b>۹۰ دن</b> (وین سمیت) کی روزانہ اسٹاک تصویریں لیجر سے دوبارہ بناتا ہے، اور پچھلے <b>۳ دن</b> میں پوسٹ ہوئی پرانی تاریخ کی دستاویز جہاں سے شروع ہو وہاں تک پیچھے جاتا ہے۔</td><td>ہاں</td><td>ہاں</td></tr>
                    <tr><td>۷</td><td>چار جگہوں پر اسٹاک کی جانچ <span class="en">inventory:verify-consistency</span></td><td>لیجر، بیچ، ویلیوایشن اور کرنٹ اسٹاک میں ہر پروڈکٹ کی مقدار ایک جیسی ہے یا نہیں۔ صرف رپورٹ کرتا ہے، خود ٹھیک نہیں کرتا۔</td><td>نہیں</td><td>ہاں</td></tr>
                    <tr><td>۸</td><td>جی آر این کی قیمت کی جانچ <span class="en">inventory:verify-costs</span></td><td>ہر جی آر این لائن کی قیمت اس کی موومنٹ اور بیچ سے ملتی ہے یا نہیں۔</td><td>نہیں</td><td>نہیں</td></tr>
                    <tr><td>۹</td><td>اسٹاک اور جنرل لیجر <span class="en">accounting:reconcile-stock-gl</span></td><td>اسٹاک کی کل قیمت انوینٹری کھاتے کے بیلنس سے ملاتا ہے۔ <b>۵۰۰۰ روپے</b> تک کا فرق نظر انداز۔</td><td>نہیں</td><td>نہیں</td></tr>
                </table>
                <p>ہر سٹیپ کی قطار میں اس کا نام، چلنے والی پوری کمانڈ، پچھلے رن کا نتیجہ اور بٹن ہوتے ہیں:</p>
                <table>
                    <tr><th>بٹن</th><th>کام</th></tr>
                    <tr><td><span class="en">Run now</span></td><td>یہی ایک کام ابھی چلائیں (نیچے دیکھیں)۔</td></tr>
                    <tr><td><span class="en">Switch off / on</span></td><td>رات کو اس سٹیپ کو چھوڑ دیں یا دوبارہ شامل کریں۔</td></tr>
                    <tr><td><span class="en">Edit</span></td><td>اس کی رات والی سیٹنگ بدلیں (مثلاً دن ۹۰ سے ۶۰)۔</td></tr>
                    <tr><td><span class="en">↑ ↓</span></td><td>ترتیب بدلیں۔</td></tr>
                    <tr><td><span class="en">Delete</span></td><td>صرف بعد میں شامل کیا گیا سٹیپ۔ پرانے شیڈول سے آئے سٹیپ صرف بند ہو سکتے ہیں۔</td></tr>
                </table>
                <p>نتیجے کے رنگ: <span class="badge b-ok">Succeeded</span> <span class="badge b-no">Failed</span> <span class="badge b-run">Running</span> <span class="badge b-wait">Queued</span> <span class="badge b-skip">Skipped</span></p>
                <figure><img src="{{ $shot('05-nightly-steps') }}" alt="رات کے سٹیپ" loading="lazy"><figcaption>رات کے سٹیپ اور ان کے بٹن</figcaption></figure>
            </section>

            <section id="repairs">
                <h2>سیٹلمنٹ کی مرمت: فرق آئے تو کیا کریں</h2>
                <p>یہ دو سٹیپ بیک اپ کے بعد اور اسٹاک کے کاموں سے پہلے چلتے ہیں، تاکہ <span class="en">Reports → Cash Collection by Distributor</span> کا رجسٹر ہر دن کیش کھاتے <span class="en">1121</span> سے برابر رہے۔ کچھ ٹھیک کرنے کو نہ ہو تو یہ کچھ نہیں بدلتے اور آؤٹ پٹ میں <span class="en">nothing to do</span> لکھتے ہیں۔ بند اکاؤنٹنگ پیریڈ کی تاریخ کبھی نہیں بدلتے۔</p>
                <table>
                    <tr><th>آؤٹ پٹ میں کیا آیا</th><th>مطلب</th><th>کیا کریں</th></tr>
                    <tr><td><span class="en">nothing to do</span></td><td>سب درست ہے۔</td><td>کچھ نہیں۔</td></tr>
                    <tr><td>سیٹلمنٹ نمبر، <span class="en">2026-09-24 → 2026-08-24</span> اور ٹیبل کی قطاریں</td><td>یہ جرنل یا ریورسل غلط تاریخ پر ہے اور اتنی قطاریں منتقل ہوں گی (یا ہو گئیں)۔</td><td><span class="en">Dry run</span> میں: فہرست دیکھیں، پھر <span class="en">Dry run</span> کا ٹک ہٹا کر دوبارہ <span class="en">Run now</span>۔ رات کو یہ خود ہو جاتا ہے۔ پھر <span class="en">Rebuild stock history</span> اس تاریخ سے چلائیں (رات کا سٹیپ ۹۰ دن خود کرتا ہے)۔</td></tr>
                    <tr><td><span class="en">skipped: a closed accounting period covers one of the dates</span></td><td>ایک تاریخ بند پیریڈ میں ہے، اس لیے کچھ نہیں بدلا۔</td><td>اکاؤنٹنٹ فیصلہ کرے: پیریڈ دوبارہ کھولے اور سٹیپ چلائے، یا نئے پیریڈ میں درستی کا جرنل بنائے۔</td></tr>
                    <tr><td><span class="en">cannot create triggers … Nothing was changed</span></td><td>ڈیٹا بیس یوزر کو ٹرگر بنانے کی اجازت نہیں، اس لیے کچھ نہیں بدلا۔</td><td>سرور پر ڈیٹا بیس یوزر کو <span class="en">TRIGGER</span> کی اجازت دیں، یا <span class="en">log_bin_trust_function_creators = 1</span> لگائیں، پھر دوبارہ چلائیں۔</td></tr>
                </table>
                <div class="note">ہاتھ سے <span class="en">Run now</span> کریں تو <span class="en">Dry run</span> پہلے سے ٹک ہوتا ہے: پہلے دیکھیں، پھر ٹک ہٹا کر چلائیں۔ رات والا سٹیپ ہمیشہ اصل میں چلتا ہے، اور اس سے پہلے بیک اپ بن چکا ہوتا ہے۔ نہ چاہیں تو سٹیپ <span class="en">Switch off</span> کر دیں۔</div>
                <p>دونوں سٹیپ چلنے کے بعد بھی رجسٹر کی <span class="en">difference</span> لائن <b>0.00</b> نہ ہو تو اس دن کیش کھاتے میں ہاتھ سے بنا جرنل دیکھیں (مثلاً سیٹلمنٹ کے بغیر وصولی)۔ وہ رجسٹر میں خود نہیں آتا؛ اکاؤنٹنٹ اسے دیکھ کر فیصلہ کرے۔</p>
            </section>

            <section id="settings">
                <h2>وقت اور سیٹنگ</h2>
                <ul>
                    <li><span class="en">Start time</span>: ڈے اینڈ کب شروع ہو (پہلے سے <span class="en">23:40</span>، جو پرانا بیک اپ کا وقت تھا)۔</li>
                    <li><span class="en">Run every night</span>: پورا ڈے اینڈ بند یا چالو۔</li>
                    <li><span class="en">Stop at the first failure</span>: ایک سٹیپ ناکام ہو تو باقی <span class="badge b-skip">Skipped</span> ہو جائیں۔ پہلے سے بند ہے، یعنی ایک ناکامی کے بعد بھی باقی جانچ چلتی رہتی ہے۔</li>
                </ul>
                <div class="shots">
                    <figure><img src="{{ $shot('04-nightly-run-settings') }}" alt="سیٹنگ" loading="lazy"><figcaption>وقت اور سیٹنگ</figcaption></figure>
                    <figure><img src="{{ $shot('15-edit-job') }}" alt="ایڈٹ" loading="lazy"><figcaption>ایک سٹیپ کی سیٹنگ بدلنا</figcaption></figure>
                </div>
                <div class="note">وقت، ترتیب اور مشترکہ سٹیپ صرف وہ بدل سکتا ہے جس کے پاس <span class="en">Change jobs</span> کے ساتھ <span class="en">All companies</span> کی اجازت ہو۔</div>
            </section>

            <section id="run-all">
                <h2>پورا ڈے اینڈ ابھی چلانا</h2>
                <ol>
                    <li><span class="en">Run day-end now</span> دبائیں۔ تصدیق کا خانہ کھلے گا جس میں سارے چالو سٹیپ لکھے ہوں گے۔</li>
                    <li>تمام کمپنیوں والا صارف چاہے تو ایک کمپنی چن سکتا ہے؛ پھر صرف وہ سٹیپ چلیں گے جو ایک کمپنی کے لیے چل سکتے ہیں۔ کمپنی والے صارف کو اپنی کمپنی چننی ضروری ہے۔</li>
                    <li><span class="en">Run</span> دبائیں۔ صفحہ فوراً واپس آ جاتا ہے اور ہر تین سیکنڈ میں خود تازہ ہوتا ہے: ہر سٹیپ پہلے <span class="badge b-wait">Queued</span> پھر <span class="badge b-run">Running</span> پھر <span class="badge b-ok">Succeeded</span>۔</li>
                </ol>
                <div class="shots">
                    <figure><img src="{{ $shot('06-run-day-end-confirm') }}" alt="تصدیق" loading="lazy"><figcaption>تصدیق کا خانہ</figcaption></figure>
                    <figure><img src="{{ $shot('07-day-end-running') }}" alt="چل رہا ہے" loading="lazy"><figcaption>چلتے ہوئے</figcaption></figure>
                    <figure><img src="{{ $shot('08-day-end-finished-steps') }}" alt="مکمل" loading="lazy"><figcaption>سب سٹیپ مکمل</figcaption></figure>
                    <figure><img src="{{ $shot('09-day-end-finished-history') }}" alt="ہسٹری" loading="lazy"><figcaption>ہسٹری میں ایک ہی بیچ کے سات رن</figcaption></figure>
                </div>
                <div class="note">ایک ڈے اینڈ چل رہا ہو تو دوسرا شروع نہیں ہوتا۔</div>
            </section>

            <section id="run-now">
                <h2>ایک کام ابھی چلانا — دن، پیچھے کی دستاویزیں اور تاریخیں</h2>
                <p>کسی سٹیپ پر <span class="en">Run now</span> دبائیں۔ خانے میں وہی سیٹنگ پہلے سے بھری ہوتی ہے جو رات کو چلتی ہے؛ صرف <b>اس ایک رن</b> کے لیے بدل سکتے ہیں، رات کی سیٹنگ نہیں بدلتی۔ <span class="en">Rebuild stock history</span> میں یہ خانے ہیں:</p>
                <table>
                    <tr><th>خانہ</th><th>مطلب</th></tr>
                    <tr><td><span class="en">Days to rebuild</span></td><td>کتنے دن پیچھے تک دوبارہ بنانا (۱ سے ۴۰۰، رات کو ۹۰)۔</td></tr>
                    <tr><td><span class="en">Include van stock</span></td><td>وین کا اسٹاک بھی۔</td></tr>
                    <tr><td><span class="en">Reach back for documents posted in the last N days</span></td><td>پچھلے N دن (۰ سے ۶۰، رات کو ۳) میں پوسٹ ہوئی کوئی پرانی تاریخ کی دستاویز ہو تو اس کی تاریخ سے دوبارہ بنانا۔</td></tr>
                    <tr><td><span class="en">From date / To date</span></td><td>صرف ہاتھ سے چلانے میں: تاریخوں کی ایک خاص حد۔ خالی ہو تو اوپر والے دن۔ <span class="en">To</span> کبھی <span class="en">From</span> سے پہلے نہیں ہو سکتی۔</td></tr>
                    <tr><td><span class="en">Dry run</span></td><td>صرف ہاتھ سے چلانے میں: کیا بدلے گا وہ دکھائے، کچھ محفوظ نہ کرے۔</td></tr>
                    <tr><td><span class="en">Company</span></td><td>صرف ایک کمپنی کا اسٹاک۔ کمپنی والے صارف کے لیے لازمی، اور صرف اپنی کمپنیاں۔</td></tr>
                </table>
                <div class="tip"><b>مثال:</b> نیسلے کی ۲ دسمبر کی سیٹلمنٹ ۴ دسمبر کو پوسٹ ہوئی۔ <span class="en">Rebuild stock history → Run now</span> کھولیں، کمپنی <span class="en">Nestlé</span>، <span class="en">From date</span> = ۲ دسمبر، <span class="en">To date</span> خالی۔ پہلے <span class="en">Dry run</span> سے دیکھ لیں، پھر بغیر <span class="en">Dry run</span> کے چلائیں۔ (رات والا رن بھی پچھلے ۳ دن کی ایسی دستاویزیں خود پکڑ لیتا ہے۔)</div>
                <div class="shots">
                    <figure><img src="{{ $shot('11-run-now-form-defaults') }}" alt="رن ناؤ" loading="lazy"><figcaption>رات والی سیٹنگ پہلے سے بھری</figcaption></figure>
                    <figure><img src="{{ $shot('12-run-now-form-dates-dry-run') }}" alt="تاریخیں" loading="lazy"><figcaption>تاریخیں، کمپنی اور <span class="en">Dry run</span></figcaption></figure>
                    <figure><img src="{{ $shot('13-dry-run-output') }}" alt="ڈرائی رن" loading="lazy"><figcaption><span class="en">Dry run</span> کا آؤٹ پٹ</figcaption></figure>
                    <figure><img src="{{ $shot('14-run-now-date-check') }}" alt="تاریخ کی جانچ" loading="lazy"><figcaption>غلط تاریخ پر روک</figcaption></figure>
                </div>
                <div class="note">صفحہ کوئی کمانڈ لائن نہیں بھیجتا: صرف فہرست والے خانے جاتے ہیں۔ اس لیے <span class="en">--post</span> یا <span class="en">--fix</span> جیسی خطرناک کمانڈ صفحے سے کبھی نہیں چل سکتی۔</div>
            </section>

            <section id="add">
                <h2>کمپنی کا اپنا سٹیپ</h2>
                <p><span class="en">+ Add a step</span> سے کسی کمپنی کا اپنا سٹیپ بنایا جا سکتا ہے، مثلاً نیسلے کے لیے ۱۲۰ دن کی اسٹاک ہسٹری، کیونکہ اس کی سیٹلمنٹ اکثر دیر سے آتی ہیں۔ کام چنیں، کمپنی چنیں، رات کو چلے یا اپنے وقت پر، اور اس کی سیٹنگ لکھیں۔ کمپنی والا صارف صرف اپنی کمپنیوں کے لیے، اور صرف وہ کام جو ایک کمپنی کے لیے چل سکتے ہیں۔</p>
                <div class="shots">
                    <figure><img src="{{ $shot('16-add-company-step') }}" alt="نیا سٹیپ" loading="lazy"><figcaption>نیا سٹیپ</figcaption></figure>
                    <figure><img src="{{ $shot('17-company-step-in-list') }}" alt="فہرست میں" loading="lazy"><figcaption>کمپنی کا نشان لگا سٹیپ فہرست میں</figcaption></figure>
                </div>
            </section>

            <section id="own-time">
                <h2>اپنے وقت والے کام</h2>
                <p>کچھ کام ڈے اینڈ کا حصہ نہیں، اپنے وقت پر روز ایک بار چلتے ہیں:</p>
                <ul>
                    <li><span class="en">07:00</span> — زیر التوا سیٹلمنٹ کی ای میل <span class="en">settlements:notify-pending</span></li>
                    <li><span class="en">03:10</span> — ۲۴ گھنٹے سے پرانی ادھوری اپ لوڈ فائلیں صاف کرنا <span class="en">settlement-attachments:prune-staging</span></li>
                </ul>
                <figure><img src="{{ $shot('18-own-time-jobs') }}" alt="اپنے وقت والے کام" loading="lazy"><figcaption>اپنے وقت والے کام</figcaption></figure>
            </section>

            <section id="history">
                <h2>ہسٹری اور آؤٹ پٹ</h2>
                <p>ہر رن یہاں لکھا جاتا ہے: کام، کمپنی، کس نے چلایا (رات، ہاتھ سے، یا چھوٹا ہوا وقت پورا کرنا)، شروع، دورانیہ اور نتیجہ۔ کام، نتیجے اور تاریخ سے فلٹر کریں۔ <span class="en">Output</span> دبانے سے کمانڈ کا پورا آؤٹ پٹ کھلتا ہے۔ ہسٹری ۱۸۰ دن تک رکھی جاتی ہے۔</p>
                <div class="shots">
                    <figure><img src="{{ $shot('19-history-filtered') }}" alt="ہسٹری" loading="lazy"><figcaption>فلٹر کے ساتھ ہسٹری</figcaption></figure>
                    <figure><img src="{{ $shot('10-run-output-rebuild') }}" alt="آؤٹ پٹ" loading="lazy"><figcaption>ایک رن کا آؤٹ پٹ</figcaption></figure>
                </div>
            </section>

            <section id="access">
                <h2>اجازتیں اور کمپنیاں</h2>
                <p>ہر بٹن کی اپنی اجازت ہے۔ شروع میں یہ <b>کسی رول کو نہیں</b> دی گئیں؛ صرف سپر ایڈمن کو سب کچھ ملتا ہے۔ سپر ایڈمن صفحے کے نیچے <span class="en">Access</span> حصے سے کسی بھی صارف کو دیتا ہے:</p>
                <table>
                    <tr><th>اجازت</th><th>کیا ملتا ہے</th></tr>
                    @foreach (\App\Support\DayEnd\DayEndAccess::PERMISSIONS as $name => $permission)
                        <tr><td>{{ $permission['urdu'] }}<br><span class="en">{{ $name }}</span></td><td><span class="en" style="white-space:normal">{{ $permission['help'] }}</span></td></tr>
                    @endforeach
                </table>
                <h3>کمپنیاں</h3>
                <ul>
                    <li><span class="en">All companies and system jobs</span> والا صارف سب کمپنیوں اور پورے سسٹم کے کاموں (بیک اپ، جی آر این، لیجر) پر کام کرتا ہے۔</li>
                    <li>باقی صارف صرف ان کمپنیوں کے لیے جن پر <span class="en">Access</span> میں ٹک لگا ہو، اور اپنی کمپنی (جو اس کے یوزر پر لکھی ہے) ہمیشہ۔ انہیں صرف ایک کمپنی والے سٹیپ نظر آتے ہیں، ہسٹری میں صرف اپنی کمپنیوں کے رن، اور ہر رن کمپنی کے ساتھ ہی چلتا ہے۔</li>
                    <li>کسی صارف کو صرف <span class="en">Run a job now</span> دیں تو اسے صرف <span class="en">Run now</span> بٹن نظر آئے گا؛ ایڈٹ، بند/چالو، ڈیلیٹ یا نیا سٹیپ نہیں۔</li>
                </ul>
                <div class="shots">
                    <figure><img src="{{ $shot('20-access-section-empty') }}" alt="ایکسس" loading="lazy"><figcaption><span class="en">Access</span> حصہ (صرف سپر ایڈمن)</figcaption></figure>
                    <figure><img src="{{ $shot('21-access-run-now-only') }}" alt="صرف رن" loading="lazy"><figcaption>ایک صارف کو صرف <span class="en">Run now</span>، ایک کمپنی</figcaption></figure>
                    <figure><img src="{{ $shot('22-access-manager-two-companies') }}" alt="دو کمپنیاں" loading="lazy"><figcaption>زیادہ بٹن، دو کمپنیاں</figcaption></figure>
                    <figure><img src="{{ $shot('23-access-list') }}" alt="فہرست" loading="lazy"><figcaption>کس کو کیا ملا</figcaption></figure>
                    <figure><img src="{{ $shot('24-user-run-now-only') }}" alt="صارف کا صفحہ" loading="lazy"><figcaption>صرف <span class="en">Run now</span> والے صارف کو یہ نظر آتا ہے</figcaption></figure>
                    <figure><img src="{{ $shot('25-user-run-form-own-company') }}" alt="اپنی کمپنی" loading="lazy"><figcaption>رن کا خانہ: صرف اپنی کمپنی</figcaption></figure>
                    <figure><img src="{{ $shot('26-user-history-own-company') }}" alt="اپنی ہسٹری" loading="lazy"><figcaption>ہسٹری: صرف اپنی کمپنی</figcaption></figure>
                    <figure><img src="{{ $shot('27-manager-two-companies') }}" alt="منیجر" loading="lazy"><figcaption>دو کمپنیوں والا منیجر</figcaption></figure>
                    <figure><img src="{{ $shot('28-manager-run-day-end-company') }}" alt="کمپنی کا ڈے اینڈ" loading="lazy"><figcaption>اپنی کمپنی کا پورا ڈے اینڈ</figcaption></figure>
                    <figure><img src="{{ $shot('29-manager-add-step-companies') }}" alt="کمپنی کا سٹیپ" loading="lazy"><figcaption>نیا سٹیپ صرف اپنی کمپنیوں کے لیے</figcaption></figure>
                </div>
                <div class="note">یہ اجازتیں <span class="en">Users / Roles</span> میں بھی نظر آتی ہیں، لیکن کمپنیوں کا ٹک صرف یہاں لگتا ہے۔ رول سے ملی اجازت یہاں <span class="en">(role)</span> لکھی آتی ہے اور یہاں سے نہیں بدلتی۔</div>
            </section>

            <section id="safety">
                <h2>حفاظت: ٹرانزیکشن، لاک، چھوٹا ہوا وقت</h2>
                <ul>
                    <li><b>ٹرانزیکشن:</b> ڈیٹا بدلنے والا ہر کام (اسٹاک کی تصویر، اسٹاک ہسٹری) ایک ٹرانزیکشن میں چلتا ہے۔ بیچ میں کوئی غلطی ہو تو اس کا بدلا ہوا سب کچھ واپس ہو جاتا ہے، اور آؤٹ پٹ میں لکھا آتا ہے: <span class="en">Nothing it changed was kept</span>۔ آدھا بنا ڈیٹا کبھی نہیں رہتا۔</li>
                    <li><b>لاک:</b> ایک کام ایک وقت میں ایک ہی بار چلتا ہے۔ دوسرا رن <span class="badge b-skip">Skipped — already running</span> لکھا جاتا ہے۔ لاک کام کی حد کے وقت کے بعد خود کھل جاتا ہے (پہلے ۲۴ گھنٹے بند رہتا تھا)۔</li>
                    <li><b>چھوٹا ہوا وقت:</b> اگر ۲۳:۴۰ پر سرور بند تھا تو اگلے ۶۰ منٹ میں جب بھی شیڈولر چلے، ڈے اینڈ پورا ہو جاتا ہے، آدھی رات کے بعد بھی (پچھلے دن کا)۔ ایک رات میں دو بار کبھی نہیں چلتا۔</li>
                    <li><b>رکا ہوا رن:</b> اگر سرور بیچ میں بند ہو جائے تو <span class="badge b-run">Running</span> ہمیشہ نہیں لٹکتا؛ حد گزرنے پر <span class="badge b-no">Failed</span> لکھ دیا جاتا ہے کہ ختم ہوئے بغیر رک گیا۔</li>
                    <li><b>صرف فہرست والی کمانڈ:</b> صفحے سے صرف یہ نو کام اور ان کے اپنے خانے چل سکتے ہیں۔</li>
                </ul>
            </section>

            <section id="bugs">
                <h2>پرانے نظام کی خرابیاں اور ان کا حل</h2>
                <table>
                    <tr><th>#</th><th>خرابی</th><th>حل</th></tr>
                    <tr><td>۱</td><td>کسی کو پتہ نہیں چلتا تھا کہ رات کو کام چلا یا ناکام ہوا؛ آؤٹ پٹ کہیں محفوظ نہیں ہوتا تھا۔</td><td>ہر رن کی ہسٹری، نتیجہ، دورانیہ اور پورا آؤٹ پٹ۔</td></tr>
                    <tr><td>۲</td><td>سٹیپ الگ الگ گھڑی کے وقت پر تھے (۲۳:۴۵، ۲۳:۵۰، ۲۳:۵۵…)۔ اسٹاک ہسٹری ۵ منٹ سے زیادہ لے تو جانچ اس کے بیچ میں چل کر غلط الارم دیتی۔</td><td>ایک کے بعد ایک ترتیب سے۔</td></tr>
                    <tr><td>۳</td><td><span class="en">withoutOverlapping</span> کا لاک ۲۴ گھنٹے کا تھا: ایک رات کام بیچ میں رکے تو اگلی رات بھی نہیں چلتا۔</td><td>ہر کام کا اپنا لاک، جو اس کی حد کے وقت پر کھل جاتا ہے۔</td></tr>
                    <tr><td>۴</td><td>سرور ۲۳:۴۰ پر بند ہو تو اس رات کا کچھ نہیں چلتا تھا۔</td><td>۶۰ منٹ تک چھوٹا وقت پورا ہوتا ہے۔</td></tr>
                    <tr><td>۵</td><td>پرانے بیک اپ کبھی نہیں ہٹتے تھے؛ ڈسک آہستہ آہستہ بھر جاتی۔</td><td><span class="en">backup:clean</span> سٹیپ شامل۔</td></tr>
                    <tr><td>۶</td><td>بیک اپ ہمیشہ گوگل ڈرائیو پر بھی جاتا تھا؛ وہاں کا لاگ ان نہ ہو تو پورا بیک اپ ناکام۔</td><td><span class="en">BACKUP_DISKS</span> سے ڈسکیں چنی جاتی ہیں۔</td></tr>
                    <tr><td>۷</td><td>ڈیٹا بدلنے والا کام بیچ میں ٹوٹے تو آدھا ڈیٹا رہ جاتا۔</td><td>ٹرانزیکشن اور مکمل واپسی۔</td></tr>
                    <tr><td>۸</td><td>کل کی دیر سے آئی سیٹلمنٹ کے لیے ہاتھ سے چلانے کا کوئی طریقہ نہیں تھا، سوائے سرور پر کمانڈ لکھنے کے۔</td><td><span class="en">Run now</span> دن، تاریخوں، کمپنی اور <span class="en">Dry run</span> کے ساتھ۔</td></tr>
                    <tr><td>۹</td><td>شیڈولر خود نہ چلے (کرون نہ لگا ہو) تو کوئی نشانی نہیں تھی۔</td><td><span class="en">Scheduler</span> کارڈ۔</td></tr>
                </table>
                <div class="warn"><b>جو ابھی باقی ہے (رپورٹ کیا گیا، بدلا نہیں):</b> آج کی اسٹاک تصویر قیمت ۲ اعشاریہ پر لیتی ہے اور اسٹاک ہسٹری ۶ اعشاریہ پر، اس لیے اصل ڈیٹا پر ۶۶ پروڈکٹس میں کل تقریباً ۲۲۴ روپے کا فرق آتا ہے۔ الارم ای میل کا پتہ ابھی <span class="en">hello@example.com</span> ہے۔</div>
            </section>

            <section id="mobile">
                <h2>موبائل پر</h2>
                <p>صفحہ موبائل پر بھی پورا چلتا ہے: کارڈ ایک کے نیچے ایک، سٹیپ کی قطاریں، اور ہسٹری کارڈ کی شکل میں۔</p>
                <div class="shots">
                    <figure class="phone"><img src="{{ $shot('30-mobile-top') }}" alt="موبائل" loading="lazy"><figcaption>اوپر کا حصہ</figcaption></figure>
                    <figure class="phone"><img src="{{ $shot('31-mobile-steps') }}" alt="موبائل سٹیپ" loading="lazy"><figcaption>سٹیپ</figcaption></figure>
                    <figure class="phone"><img src="{{ $shot('32-mobile-history') }}" alt="موبائل ہسٹری" loading="lazy"><figcaption>ہسٹری</figcaption></figure>
                </div>
            </section>

            <section id="server">
                <h2>سرور پر ایک بار کا کام</h2>
                <ol>
                    <li>نئے ٹیبل اور اجازتیں: <pre>php artisan migrate</pre></li>
                    <li>کرون میں یہ ایک لائن (اگر پہلے سے نہیں)۔ اس کے بغیر رات کو کچھ نہیں چلتا اور <span class="en">Scheduler</span> کارڈ سرخ رہتا ہے: <pre>* * * * * cd /path/to/app &amp;&amp; php artisan schedule:run &gt;&gt; /dev/null 2&gt;&amp;1</pre></li>
                    <li><span class="en">.env</span> میں الارم کا پتہ اور بیک اپ ڈسکیں: <pre>BACKUP_NOTIFICATION_EMAIL=you@yourcompany.com
BACKUP_DISKS=backup,google</pre> گوگل ڈرائیو کا لاگ ان نہ ہو تو <span class="en">BACKUP_DISKS=backup</span> لکھیں۔</li>
                    <li>ہاتھ سے <span class="en">Run now</span> صفحے کا جواب دینے کے بعد چلتا ہے، اس لیے سرور <span class="en">PHP-FPM</span> (nginx یا Apache) پر ہو؛ <span class="en">php artisan serve</span> پر نہیں چلتا۔ کسی کیو ورکر کی ضرورت نہیں۔</li>
                </ol>
                <p>سرور کے ٹرمینل سے بھی چلا سکتے ہیں:</p>
                <pre>php artisan day-end:run                        # whole day-end now
php artisan day-end:run snapshot-rebuild       # one job, its nightly settings
php artisan day-end:run snapshot-rebuild --supplier_id=3</pre>
                <div class="tip">پہلی رات اگر <span class="en">migrate</span> ۲۳:۴۰ اور ۰۱:۰۰ کے بیچ چلا ہو تو اس رات کا ڈے اینڈ دوبارہ نہیں چلتا، کیونکہ پرانا شیڈول اسے پہلے ہی چلا چکا ہوتا ہے۔</div>
            </section>

            <section id="faq">
                <h2>عام سوالات</h2>
                <p><b>سوال:</b> <span class="en">Scheduler: not running</span> لکھا ہے۔<br><b>جواب:</b> سرور پر کرون کی لائن نہیں لگی یا بند ہے۔ اوپر "سرور پر ایک بار کا کام" دیکھیں۔</p>
                <p><b>سوال:</b> میرا رن <span class="badge b-wait">Queued</span> پر رکا ہے۔<br><b>جواب:</b> سرور <span class="en">php artisan serve</span> پر ہے یا رن کے دوران رک گیا۔ چھ گھنٹے بعد یہ خود <span class="badge b-no">Failed</span> ہو جائے گا؛ دوبارہ <span class="en">Run now</span> دبائیں۔</p>
                <p><b>سوال:</b> <span class="en">Skipped — already running</span> کیوں؟<br><b>جواب:</b> وہی کام پہلے سے چل رہا تھا (رات کا یا کسی اور کا)۔ ختم ہونے دیں اور ہسٹری دیکھیں۔</p>
                <p><b>سوال:</b> کمپنی والے صارف کو بیک اپ کیوں نظر نہیں آتا؟<br><b>جواب:</b> بیک اپ اور جی آر این/لیجر جانچ پورے سسٹم کے کام ہیں؛ یہ صرف <span class="en">All companies</span> والے کو ملتے ہیں۔</p>
                <p><b>سوال:</b> جانچ ناکام ہوئی تو کیا کروں؟<br><b>جواب:</b> <span class="en">Output</span> کھولیں: اس میں لکھا ہوتا ہے کون سی پروڈکٹ یا جی آر این میں فرق ہے اور ٹھیک کرنے کی کمانڈ کیا ہے۔ وہ کمانڈ سرور پر احتیاط سے، پہلے بغیر <span class="en">--fix</span> کے، چلائیں۔</p>
            </section>
        </main>
    </div>
</body>
</html>
