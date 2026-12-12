{{-- Urdu help of the Tickets pages, shown in <x-register-help page="tickets" />. --}}
<section data-topic="what">
    <h2>ٹکٹ کیا ہے؟</h2>
    <p>ٹکٹ ایک درخواست ہے جو کمپنی کا صارف ایڈمن کو بھیجتا ہے، مثلاً قیمت بدلوانا، نیا آئٹم یا اسٹاک ایڈجسٹمنٹ۔ ایڈمن جب تک <b>منظور</b> نہ کرے، نظام میں کچھ نہیں بدلتا۔ منظوری پر وہی تبدیلی ہوتی ہے جو عام اسکرین سے کرنے پر ہوتی۔</p>
</section>
<section data-topic="create">
    <h2>ٹکٹ کیسے بنائیں</h2>
    <ol>
        <li>اوپر <span class="en">New ticket</span> دبائیں۔</li>
        <li><span class="en">Ticket type</span> میں سے قسم چنیں، عنوان اور چاہیں تو وجہ لکھیں۔</li>
        <li>فارم بھریں اور <span class="en">Submit for approval</span> ایک بار دبائیں۔</li>
    </ol>
    <div class="note">ٹکٹ بنتے ہی ایڈمن کو ای میل جاتی ہے؛ منظوری یا رد پر بنانے والے کو ای میل آتی ہے۔</div>
</section>
<section data-topic="types">
    <h2>ٹکٹ کی اقسام</h2>
    <table>
        <thead><tr><th>قسم</th><th>منظوری پر کیا ہوتا ہے</th></tr></thead>
        <tbody>
            <tr><td><span class="en">Price / Reorder Update</span></td><td>پروڈکٹ اور بیچز کی قیمت بدلتی ہے اور <span class="en">Price Change Log</span> میں درج ہوتی ہے</td></tr>
            <tr><td><span class="en">New SKU Add</span></td><td>نیا آئٹم بن جاتا ہے</td></tr>
            <tr><td><span class="en">Activate / Deactivate SKU</span></td><td>آئٹم کی حالت بدل جاتی ہے (غیر فعال کرنے کے لیے گودام اور وینز پر مقدار صفر ہونی چاہیے)</td></tr>
            <tr><td><span class="en">Stock Adjustment</span></td><td>ایڈجسٹمنٹ بن کر پوسٹ ہوتی ہے: اسٹاک اور جرنل انٹری</td></tr>
            <tr><td><span class="en">Supplier Ledger / Claim Entry</span></td><td>صرف اندراج بنتا ہے، پوسٹ نہیں ہوتا</td></tr>
            <tr><td><span class="en">New Customer</span></td><td>کسٹمر بن جاتا ہے</td></tr>
            <tr><td><span class="en">Goods Taken Back from Shop</span></td><td>مال گودام میں واپس آ جاتا ہے، دکان کا بقایا اتنا کم ہو جاتا ہے اور جرنل انٹری بنتی ہے</td></tr>
            <tr><td><span class="en">Shop Balance Transfer</span></td><td>دکان کا بقایا ایک سیلز مین کے کھاتے سے دوسرے کے کھاتے میں منتقل ہو جاتا ہے</td></tr>
        </tbody>
    </table>
</section>
<section data-topic="price">
    <h2>قیمت بدلوانا</h2>
    <ul>
        <li>جو قیمت بدلنی ہے صرف وہی لکھیں؛ خالی خانے کا مطلب ہے "تبدیلی نہیں"۔</li>
        <li><span class="en">All batches</span> یا <span class="en">Selected batches</span> چنیں۔ اگر چنی ہوئی سب بیچز پہلے ہی اسی قیمت پر ہوں تو ٹکٹ نہیں بنتا۔</li>
        <li>اگر ٹکٹ بننے کے بعد کسی اور نے وہی قیمت بدل دی ہو تو منظوری رک جاتی ہے، تاکہ نئی قیمت چپکے سے نہ مٹے۔ ٹکٹ <span class="en">Edit</span> کر کے نئی قیمت کی تصدیق کریں۔</li>
    </ul>
</section>
<section data-topic="adjustment">
    <h2>اسٹاک ایڈجسٹمنٹ</h2>
    <ul>
        <li>گودام اور بیچ چنیں، پھر گنی ہوئی مقدار لکھیں۔ فرق اور مالیت بیچ کی اپنی لاگت پر خود نکلتی ہے؛ ٹکٹ سے <span class="en">Unit cost</span> نہیں بدلتی۔</li>
        <li>ایک بیچ ایک وقت میں صرف ایک زیر التوا ٹکٹ پر ہو سکتا ہے۔ دوسری گنتی ہو تو پہلا ٹکٹ ہی <span class="en">Edit</span> کریں۔</li>
        <li>اگر گنتی کے بعد بیچ کا اسٹاک بدل گیا ہو (فروخت، وصولی، کوئی اور ایڈجسٹمنٹ) تو منظوری رک جاتی ہے اور دونوں مقداریں دکھائی جاتی ہیں۔ دوبارہ گن کر ٹکٹ <span class="en">Edit</span> کریں؛ ایڈٹ پر سسٹم کی موجودہ مقدار خود آ جاتی ہے۔</li>
        <li><span class="en">Selling cost</span> صرف تب بدلتی ہے جب ٹکٹ میں نئی قیمت لکھی گئی ہو۔</li>
    </ul>
</section>
<section data-topic="transfer">
    <h2>دکان کا بقایا منتقل کرنا</h2>
    <ul>
        <li>ایک ٹکٹ میں ایک دکان۔ پہلے وہ سیلز مین چنیں جس کے کھاتے میں بقایا ہے، پھر دکان (صرف وہ دکانیں آتی ہیں جن کا اس سیلز مین پر بقایا ہے)، پھر جس سیلز مین کو منتقل کرنا ہے۔</li>
        <li><span class="en">Part of it</span> میں رقم لکھیں، یا <span class="en">Full balance</span> چنیں۔ جتنی رقم پہلے کھاتے سے کٹتی ہے بالکل اتنی ہی دوسرے کھاتے میں جمع ہوتی ہے۔ وجہ لکھنا لازمی ہے۔</li>
        <li>اگر دوسرے سیلز مین کا اس دکان کے ساتھ کھاتا نہیں تو منظوری پر نیا کھاتا خود کھل جاتا ہے۔</li>
        <li>کمپنی کا صارف صرف اپنی کمپنی کے سیلز مینوں میں منتقلی کر سکتا ہے؛ ایڈمن کسی بھی کمپنی کے سیلز مینوں میں۔</li>
        <li>منظوری پر بقایا دوبارہ چیک ہوتا ہے۔ اگر اس دوران بقایا رقم سے کم ہو گیا ہو تو منظوری رک جاتی ہے۔ <span class="en">Full balance</span> منظوری کے وقت کا پورا بقایا منتقل کرتا ہے۔</li>
        <li>ہر منتقلی کا نمبر (<span class="en">CBT-…</span>) بنتا ہے اور دونوں کھاتوں کی اسٹیٹمنٹ میں وجہ کے ساتھ درج ہوتی ہے۔ پوری فہرست <span class="en">Settings › Balance Transfers</span> میں ہے۔</li>
    </ul>
</section>
<section data-topic="goods-return">
    <h2>دکان سے مال واپس لینا</h2>
    <ul>
        <li>جب دکاندار پیسے نہ دے اور ادھار پر دیا ہوا مال واپس لیا جائے۔ پہلے سیلز مین چنیں، پھر دکان (صرف وہ دکانیں آتی ہیں جن کا اس سیلز مین پر بقایا ہے) اور وہ گودام جس میں مال واپس جائے گا۔</li>
        <li>ہر لائن میں پروڈکٹ، بیچ اور مقدار لکھیں۔ <span class="en">Rate</span> خود بیچ کی فروخت کی قیمت سے آتا ہے؛ ضرورت ہو تو بدل سکتے ہیں۔ مقدار × ریٹ جتنی رقم دکان کے کھاتے سے کم ہوتی ہے۔</li>
        <li>اگر مال کی قیمت دکان کے بقایا سے زیادہ ہو تو ٹکٹ نہیں بنتا۔ منظوری پر بقایا دوبارہ چیک ہوتا ہے۔</li>
        <li>منظوری پر اسٹاک ایڈجسٹمنٹ بن کر پوسٹ ہوتی ہے: مال بیچ کی لاگت پر گودام میں آتا ہے، <span class="en">Stock In Hand</span> بڑھتا اور <span class="en">Cost of Goods Sold</span> کم ہوتا ہے، <span class="en">Sales</span> اور <span class="en">Debtors</span> مال کی رقم جتنے کم ہوتے ہیں، اور دکان کی اسٹیٹمنٹ میں <span class="en">return credit</span> درج ہوتا ہے۔</li>
        <li>یہی کام <span class="en">Stock Adjustments › Goods taken back</span> سے بھی ہو سکتا ہے۔</li>
    </ul>
</section>
<section data-topic="status">
    <h2>ٹکٹ کی حالت (ٹیبز)</h2>
    <ul>
        <li><span class="en">Pending</span>: فیصلے کا انتظار۔ اس دوران آپ ٹکٹ <span class="en">Edit</span> یا <span class="en">Delete</span> کر سکتے ہیں۔</li>
        <li><span class="en">Approved</span>: منظور ہوا اور تبدیلی ہو گئی۔ اس کے بعد ٹکٹ نہ بدلا جا سکتا ہے نہ مٹایا جا سکتا ہے۔</li>
        <li><span class="en">Rejected</span>: مسترد، کچھ نہیں بدلا۔ وجہ ٹکٹ کے صفحے پر دکھائی دیتی ہے۔</li>
        <li><span class="en">All</span>: سب ٹکٹ۔</li>
    </ul>
</section>
<section data-topic="filters">
    <h2>فلٹر</h2>
    <p>اوپر <span class="en">Filters</span> دبائیں: تلاش (نمبر، عنوان، وجہ)، تاریخ، کمپنی، قسم، بنانے والا اور منظور / رد کرنے والا۔ لگے ہوئے فلٹر چِپس کی صورت میں اوپر دکھتے ہیں؛ ✕ سے ہٹائیں۔</p>
</section>
<section data-topic="admin">
    <h2>ایڈمن کے لیے: منظوری یا رد</h2>
    <ol>
        <li>ٹکٹ کھولیں؛ پرانی اور نئی قیمت، فرق، بیچز اور وجہ ایک ہی صفحے پر ہیں۔</li>
        <li><span class="en">Approve</span> دبائیں اور تصدیق کریں۔ اسٹاک ایڈجسٹمنٹ، مال کی واپسی اور بقایا منتقلی پر اپنا پاس ورڈ بھی لکھنا ہوتا ہے۔</li>
        <li>مسترد کرنے کے لیے وجہ لکھ کر <span class="en">Reject</span> دبائیں۔</li>
    </ol>
    <div class="note">اگر منظوری ممکن نہ ہو تو وجہ لکھی آتی ہے اور ٹکٹ <span class="en">Pending</span> ہی رہتا ہے؛ کچھ نہیں بدلتا۔</div>
    <p>تصویروں کے ساتھ مکمل گائیڈ: <a href="{{ route('tickets.help') }}" target="_blank" rel="noopener" class="en">User manual</a></p>
</section>
