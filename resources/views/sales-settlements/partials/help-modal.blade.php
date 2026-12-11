{{-- Settlement help, in Urdu, split by section so each one stays short. A "?" beside a section heading
     (<x-settlement-section-help section="..." />) opens that section's topic (event "ss-help-section");
     the Help button in the header (event "ss-help") opens the list of topics. Include once per page. --}}
@php
    $ssHelpTopics = [
        'items' => ['title' => 'مال کا حساب (Batch-wise)', 'lines' => [
            'گاڑی پر ہر بیچ کا مال: بکا + واپس + کمی + B/F Out = جتنا نکلا تھا۔',
            'واپس آیا مال اسی بیچ میں اسی گودام میں جاتا ہے۔',
            'کمی (Shortage) کی قیمت خرچ بنتی ہے؛ B/F In صرف معلومات کے لیے ہے۔',
            'عام غلطی: Sold بھرنے کے بعد Returned دیکھنا بھول جانا۔',
        ]],
        'credit' => ['title' => 'ادھار فروخت (Credit Sales)', 'lines' => [
            'مال ادھار پر دیا: رقم کسٹمر کے کھاتے (ڈیبٹرز) میں جاتی ہے، کیش نہیں آتا۔',
            'PB پچھلا بیلنس ہے، BAL اس سیلز مین کے ساتھ نیا بیلنس۔',
            'انوائس کی تصویر یا PDF لگائیں تاکہ بعد میں ثبوت رہے۔',
            'ادھار اور ٹرانسفر مل کر بکے ہوئے مال سے زیادہ نہیں ہو سکتے۔',
        ]],
        'recoveries' => ['title' => 'وصولی (Recoveries)', 'lines' => [
            'پرانے ادھار کی وصولی؛ ہر صورت میں کسٹمر کا بیلنس کم ہوتا ہے۔',
            'کیش وصولی 1121 Cash میں، آن لائن وصولی چنے ہوئے بینک میں جاتی ہے۔',
            'آن لائن وصولی کے لیے ٹرانسفر کا ثبوت لگائیں۔',
        ]],
        'cheques' => ['title' => 'چیک (Cheque Payments)', 'lines' => [
            'چیک 1122 Cheques in Hand میں جاتا ہے، بینک رجسٹر میں نہیں۔',
            'کلیئر ہونا یا کیش واپس آنا بعد میں Cheque Register سے ہوتا ہے۔',
            'جس سیٹلمنٹ کا کوئی چیک کلیئر ہو چکا ہو وہ ریورس نہیں ہو سکتی۔',
        ]],
        'bank' => ['title' => 'بینک ٹرانسفر اور بینک سلپ', 'lines' => [
            'ٹرانسفر: کسٹمر نے آن لائن بھیجا۔ سلپ: سیلز مین نے خود بینک میں جمع کرایا۔',
            'دونوں چنے ہوئے بینک میں جاتے ہیں اور بینک رجسٹر میں "Booked by settlement" لائن بنتی ہے۔',
            'صحیح بینک، تاریخ اور ریفرنس لکھیں؛ سٹیٹمنٹ آنے پر یہی لائن کنفرم ہوتی ہے۔',
        ]],
        'cash' => ['title' => 'کیش (نوٹوں کی گنتی)', 'lines' => [
            'ہر نوٹ کی تعداد لکھیں؛ کل کیش 1121 Cash میں جاتا ہے۔',
            'متوقع کیش سے زیادہ ہو تو 4250 Settlement Excess میں، کم ہو تو Shortage خرچ بنتا ہے۔',
            'ریزگاری کی رقم Loose Cash/Coins میں لکھیں۔',
        ]],
        'expenses' => ['title' => 'اخراجات (Expenses)', 'lines' => [
            'سیلز مین کے خرچ (ٹول، کھانا، لوڈر) متوقع کیش سے کم ہوتے ہیں۔',
            'AMR، ایڈوانس ٹیکس اور Percentage Expense نیلے لنک سے اپنے پاپ اپ میں بھریں۔',
            'خالی لائن چھوڑ سکتے ہیں؛ رقم ہو تو اکاؤنٹ ضروری ہے۔',
        ]],
        'summary' => ['title' => 'خلاصہ (Sales Summary)', 'lines' => [
            'یہ حصہ خود حساب کرتا ہے: Net Sale، وصولیاں، متوقع کیش، خرچ اور Short/Excess۔',
            'Short/Excess صفر کے قریب ہونا چاہیے؛ نہ ہو تو اوپر کی اینٹریاں دوبارہ دیکھیں۔',
            'Profit Analysis صرف دیکھنے کے لیے ہے، کھاتے میں نہیں جاتا۔',
        ]],
        'posting' => ['title' => 'Post اور Revert', 'lines' => [
            'Draft میں سب بدلا جا سکتا ہے؛ Post کرنے پر ایک جرنل بنتا ہے اور سٹاک، وین اور کسٹمر کھاتے بدلتے ہیں۔',
            'Revert سے سب الٹا ہو کر سیٹلمنٹ دوبارہ Draft بنتی ہے۔',
            'Revert نہیں ہوتا اگر کوئی چیک کلیئر ہو چکا ہو، زیادہ کیش تنخواہ میں دیا جا چکا ہو یا بینک لائن ری کنسائل ہو چکی ہو۔',
        ]],
        // Empty bottle security (Nestle 19L water). A topic with "blocks": each block is a heading with plain points
        // ("lines"), numbered steps ("steps") or a flow of boxes ("flow"); "code" lines are shown left-to-right.
        'bottles' => ['title' => 'خالی بوتل سیکیورٹی (نیسلے 19 لیٹر)', 'lines' => [
            'گاہک خالی بوتل کی سیکیورٹی دیتا ہے، تقریباً 1200 روپے فی بوتل؛ یہ ہماری آمدنی نہیں، کمپنی کی امانت ہے۔',
            'سیلز مین یہ رقم اسی دن کے کیش میں لاتا ہے، اس لیے اسے سیٹلمنٹ کے "Empty Bottle Security" کارڈ میں لکھنا ضروری ہے۔',
            'کارڈ صرف اسی کمپنی پر نظر آتا ہے جس پر سپلائر میں "Empty bottle security" آن ہو۔',
        ], 'blocks' => [
            ['heading' => 'رقم کا سفر (ایک نظر میں)', 'flow' => [
                ['گاہک', 'بوتل کی سیکیورٹی دیتا ہے'],
                ['سیلز مین', 'رقم دن کے کیش میں لاتا ہے'],
                ['سیٹلمنٹ کارڈ', 'بوتلیں × ریٹ لکھیں'],
                ['Post', '`2160 Empty Bottle Security Payable`'],
                ['مہینے کا آخر', 'سپلائر لیجر میں BS لائن'],
                ['کمپنی', 'رقم کمپنی کے کھاتے میں'],
            ]],
            ['heading' => 'سیٹلمنٹ میں کیسے بھریں', 'steps' => [
                'سیل سیٹلمنٹ کھولیں اور نیسلے 19 لیٹر کا Goods Issue چنیں؛ کمپنی چنتے ہی نیلا "Empty Bottle Security" کارڈ کھل جاتا ہے۔',
                '"+ Add Line" دبائیں۔ گاہک چنیں؛ یہ اختیاری ہے، مگر واپسی کے وقت پہچان کے لیے بہتر ہے۔',
                'قسم چنیں: Received = گاہک نے سیکیورٹی دی؛ Refunded = گاہک نے بوتل واپس کی اور ہم نے سیکیورٹی لوٹائی۔',
                'بوتلوں کی تعداد لکھیں؛ ریٹ سپلائر سے خود آ جاتا ہے، یعنی 1200، ضرورت ہو تو بدل لیں۔ رقم = بوتلیں × ریٹ خود بنتی ہے۔',
                'نیچے Sales Summary میں "`Bottle Security (net)`" کی لائن آ جاتی ہے اور متوقع کیش اتنا ہی بڑھ جاتا ہے۔',
                'نوٹوں کی گنتی میں بوتل کی رقم سمیت پورا کیش لکھیں؛ Short/Excess صفر آنا چاہیے۔',
                'Save کریں، پھر Post کریں۔',
            ]],
            ['heading' => 'مثال', 'lines' => [
                'آج 3 گاہکوں نے 5 بوتلوں کی سیکیورٹی دی اور 1 گاہک نے 1 بوتل واپس کی۔',
                '`Received: 5 × 1200 = 6,000` ، `Refunded: 1 × 1200 = 1,200` ، `Net = 4,800`۔',
                'اگر مال کی فروخت کا متوقع کیش 100,000 ہے تو اب متوقع کیش 104,800 ہوگا، اور سیلز مین 104,800 کیش جمع کرائے گا۔',
                'Short/Excess = 0؛ 4,800 کی آمدنی نہیں بنتی، نہ ہی `4250 Excess Income` میں جاتی ہے۔',
            ]],
            ['heading' => 'کھاتے (Post پر کیا بنتا ہے)', 'lines' => [
                'Received: `Dr 1123 Salesman Clearing / Cr 2160 Empty Bottle Security Payable`۔',
                'Refunded: الٹ، یعنی `Dr 2160 / Cr 1123`۔',
                'کیش `1121 Cash` میں باقی کیش کی طرح ہی جاتا ہے؛ سیلز، منافع اور سٹاک پر کوئی اثر نہیں۔',
                'Revert کرنے پر یہ لائنیں بھی پورے جرنل کے ساتھ الٹ جاتی ہیں۔',
            ]],
            ['heading' => 'مہینے کے آخر میں (سپلائر لیجر)', 'steps' => [
                '`Reports → Supplier Ledger Register` کھولیں اور نیسلے 19 لیٹر چنیں۔',
                'نیلے "Empty bottle security" کارڈ میں "Still to hand over" والی رقم دیکھیں؛ یہ Post شدہ سیٹلمنٹس کی کل سیکیورٹی میں سے پہلے دی گئی رقم نکال کر بنتی ہے۔',
                '"`Hand over … (BS entry)`" بٹن دبائیں؛ قسم BS، تاریخ، ڈاکیومنٹ نمبر اور Bottle Security رقم خود بھر جاتی ہے۔',
                'Save کر کے Post کریں: `Dr 2160 / Cr 2111 Creditors`۔ سپلائر لیجر کا بیلنس بل کی طرح کم ہوتا ہے، اور 2160 صفر ہو جاتا ہے۔',
            ]],
            ['heading' => 'انویسٹمنٹ سمری اور رپورٹیں برابر کیوں رہتی ہیں', 'lines' => [
                'بوتل کی رقم دن کے کیش میں آتی ہے، اس لیے Investment Summary میں "`6a Bottle Security Payable (−)`" کی لائن اتنی ہی رقم منفی کر دیتی ہے؛ انویسٹمنٹ میں جھوٹا اضافہ نہیں ہوتا۔',
                'مہینے کے آخر میں BS لائن Post ہونے پر Ledger Amount کم ہوتا ہے اور Bottle Security Payable بھی اتنا ہی کم ہوتا ہے؛ کل انویسٹمنٹ پر خالص اثر صفر۔',
                'Daily Business Summary اور ڈیش بورڈ میں بھی یہی لائن دکھائی جاتی ہے؛ Trial Balance میں 2160 کا بیلنس ابھی کمپنی کو دینے والی رقم ہے۔',
                'باقی کمپنیوں پر کوئی فرق نہیں: ان کا کارڈ نظر نہیں آتا اور ان کے حساب میں کچھ نہیں بدلتا۔',
            ]],
            ['heading' => 'دھیان رکھیں', 'lines' => [
                'بوتل کی رقم Expenses یا Cash کے کسی اور خانے میں مت لکھیں؛ صرف اسی کارڈ میں لکھیں۔',
                'Refund اس سے زیادہ نہ لکھیں جتنا اس دن واقعی گاہک کو دیا گیا۔',
                'اگر کسی مہینے کی BS لائن Post ہو جانے کے بعد اسی مہینے کی کوئی سیٹلمنٹ Revert کی جائے تو "Still to hand over" منفی ہو سکتا ہے؛ سیٹلمنٹ درست کر کے دوبارہ Post کریں یا اگلے مہینے کی BS لائن کم رکھیں۔',
                'کمپنی کا ریٹ بدلے تو سپلائر Edit میں Rate بدل دیں؛ پرانی سیٹلمنٹس اپنے ریٹ پر ہی رہتی ہیں۔',
            ]],
            ['heading' => 'پروڈکشن پر لگانے کا طریقہ (ایک بار)', 'steps' => [
                'سرور پر پروجیکٹ کے فولڈر میں جائیں اور پہلے بیک اپ لیں: `php artisan backup:run`، یا ڈیٹا بیس کا مکمل dump۔',
                'کوڈ لیں: `git pull origin main`',
                'ضرورت ہو تو: `composer install --no-dev --optimize-autoloader`',
                'ڈیٹا بیس اپڈیٹ کریں: `php artisan migrate --force`',
                'کیش صاف کریں: `php artisan optimize:clear`؛ اگر سرور پر کیش استعمال ہوتا ہے تو اس کے بعد `php artisan optimize` بھی چلائیں۔',
                'چیک کریں: `Suppliers → Nestle Pakistan-HOD 19L` کھولیں؛ "Empty bottle security" آن اور ریٹ 1200 ہونا چاہیے۔ Migration یہ خود آن کرتی ہے۔',
                'چیک کریں: Chart of Accounts میں `2160 Empty Bottle Security Payable` موجود ہو؛ یہ `2100 Current Liabilities` کے نیچے بنتا ہے۔',
                'ایک سیٹلمنٹ کھول کر نیلا کارڈ دیکھ لیں۔ پرانی سیٹلمنٹس، لیجر اور رپورٹیں ویسی کی ویسی رہتی ہیں۔',
            ], 'code' => [
                'git pull origin main',
                'php artisan migrate --force',
                'php artisan optimize:clear',
            ]],
        ]],
        // One product sold at a Commercial and a Domestic rate (Nestle 19L water).
        'rates' => ['title' => 'کمرشل اور ڈومیسٹک ریٹ (ایک پروڈکٹ، دو ریٹ)', 'lines' => [
            'نیسلے 19 لیٹر کی ایک ہی بوتل کمپنی سے ایک ہی قیمت پر آتی ہے، مگر Commercial گاہک کو ایک ریٹ پر اور Domestic گاہک کو دوسرے ریٹ پر بکتی ہے۔',
            'کون سی بوتل کس ریٹ پر بکی، یہ سیل کے بعد پتا چلتا ہے؛ اس لیے سٹاک ایک ہی پروڈکٹ پر رہتا ہے اور تقسیم صرف سیل سیٹلمنٹ میں ہوتی ہے۔',
            'Batch Transfer کی ضرورت نہیں؛ GRN اور Goods Issue پہلے کی طرح ایک ہی پروڈکٹ پر بنتے ہیں۔',
        ], 'blocks' => [
            ['heading' => 'ریٹ کہاں سے آتے ہیں', 'lines' => [
                'Commercial ریٹ = بیچ کی Selling Price، جو GRN بناتے وقت ہر لائن پر لکھی جاتی ہے (خالی ہو تو پروڈکٹ کی Selling price)۔',
                'Domestic ریٹ = `Products → Pure Life Water 18.9L(Market) → Edit → Domestic selling price`۔',
                'سپلائر پر سوئچ: `Suppliers → Nestle Pakistan-HOD 19L → Edit → Sells at a Commercial and a Domestic rate`۔ یہ آن ہو تبھی سیٹلمنٹ میں Domestic خانہ آتا ہے۔',
                'ریٹ بدلنا ہو تو پروڈکٹ میں Domestic selling price بدل دیں؛ پرانی سیٹلمنٹس اپنے محفوظ کیے ریٹ پر ہی رہتی ہیں، Edit کرنے پر بھی۔',
            ]],
            ['heading' => 'پورا سفر (ایک نظر میں)', 'flow' => [
                ['GRN', 'ایک پروڈکٹ، مثلاً 60 بوتلیں، کاسٹ 410، Selling 415'],
                ['Goods Issue', 'وین کو 60 بوتلیں، ایک ہی لائن'],
                ['سیل', 'سیلز مین Commercial اور Domestic دونوں کو بیچتا ہے'],
                ['سیٹلمنٹ', 'Sold میں کل بوتلیں، نیچے Domestic خانے میں ڈومیسٹک بوتلیں'],
                ['Post', 'سیلز = Commercial × 415 + Domestic × 420'],
            ]],
            ['heading' => 'سیٹلمنٹ میں کیسے بھریں', 'steps' => [
                'سیل سیٹلمنٹ کھولیں اور نیسلے 19 لیٹر کا Goods Issue چنیں۔',
                'ہر بیچ کی لائن پر Sold میں کل بکی ہوئی بوتلیں لکھیں، Commercial اور Domestic ملا کر۔',
                'Sold کے نیچے پیلے "`Domestic @ 420.00`" خانے میں صرف ڈومیسٹک بوتلیں لکھیں؛ نیچے "`Commercial …`" خود بن جاتا ہے۔',
                'Domestic کبھی Sold سے زیادہ نہیں ہو سکتا: Sold سے زیادہ Domestic لکھیں تو Sold خود بڑھ جاتا ہے، مگر صرف اتنا جتنی بوتلیں لائن پر ایشو ہوئیں (Returned اور Shortage نکال کر)؛ اس سے زیادہ لکھیں تو Domestic اسی حد پر رک جاتا ہے۔',
                'Returned اور Shortage پہلے کی طرح لکھیں؛ ان کی قیمت بیچ کے ریٹ پر لگتی ہے۔',
                'نیچے Value Totals میں Sold کی رقم کے ساتھ "`Com … · Dom …`" دکھتا ہے اور Sales Summary کی Net Sale خود بدل جاتی ہے۔',
                'نوٹوں کی گنتی میں پورا کیش لکھیں؛ Short/Excess صفر آنا چاہیے۔ پھر Save اور Post کریں۔',
            ]],
            ['heading' => 'مثال', 'lines' => [
                'وین پر 60 بوتلیں گئیں: 50 بکیں، 8 واپس آئیں، 2 شارٹ۔ 50 میں سے 20 Domestic تھیں۔',
                'Sold = 50، Domestic = 20، یعنی Commercial = 30۔',
                '`Sales = 30 × 415 + 20 × 420 = 12,450 + 8,400 = 20,850`۔',
                'COGS پہلے جیسی: `50 × 410 = 20,500`؛ سٹاک، وین اور COGS پر Domestic کا کوئی اثر نہیں۔',
            ]],
            ['heading' => 'کھاتے اور رپورٹیں', 'lines' => [
                'Post پر جرنل پہلے جیسا ہی بنتا ہے؛ بس `4110 Sales` میں رقم Commercial اور Domestic دونوں ملا کر جاتی ہے۔',
                'Revert کرنے پر سب الٹ جاتا ہے اور Domestic کی تعداد سیٹلمنٹ میں محفوظ رہتی ہے؛ Edit کر کے دوبارہ Post کر سکتے ہیں۔',
                'Show اور Print پر Sold کے نیچے "`Commercial … · Domestic … at 420.00`" دکھتا ہے۔',
                'Investment Summary، Daily Sales، Trial Balance اور باقی رپورٹیں سیٹلمنٹ کی کل سیلز رقم لیتی ہیں، اس لیے سب برابر رہتی ہیں۔',
                'الگ الگ تعداد اور رقم دیکھنی ہو تو: `Reports → Commercial / Domestic Sales`۔ اس میں دن، سیلز مین، گاڑی، پروڈکٹ یا سیٹلمنٹ کے حساب سے Commercial اور Domestic بوتلیں، ان کی رقم اور Domestic سے ملنے والی اضافی رقم آتی ہے، Excel کے ساتھ۔',
            ]],
            ['heading' => 'دھیان رکھیں', 'lines' => [
                'پرانی "Pure Life Water 18.9L(Domestic)" پروڈکٹ بند (Inactive) کر دی گئی ہے؛ اب سب کچھ "(Market)" پروڈکٹ پر ہوتا ہے۔',
                'Migration اسے صرف تبھی بند کرتی ہے جب اس پر کوئی سٹاک یا ریکارڈ نہ ہو۔',
                'باقی کمپنیوں پر کوئی فرق نہیں: نہ ان کی پروڈکٹ میں Domestic selling price کا خانہ آتا ہے، نہ سیٹلمنٹ میں Domestic خانہ، اور حساب پہلے جیسا رہتا ہے۔',
            ]],
            ['heading' => 'پروڈکشن پر لگانے کا طریقہ (ایک بار)', 'steps' => [
                'پہلے ڈیٹا بیس کا بیک اپ لیں: `php artisan backup:run --only-db`',
                'کوڈ لیں: `git pull origin main`',
                'ڈیٹا بیس اپڈیٹ کریں: `php artisan migrate --force`',
                'کیش صاف کریں: `php artisan optimize:clear`',
                'چیک کریں: سپلائر پر سوئچ آن، Market پروڈکٹ پر Domestic selling price 420، اور Domestic پروڈکٹ Inactive۔',
            ], 'code' => [
                'php artisan backup:run --only-db',
                'git pull origin main',
                'php artisan migrate --force',
                'php artisan optimize:clear',
            ]],
        ]],
    ];

    // Escapes a help line and shows `...` parts (account codes, commands, menu paths) left-to-right inside the Urdu text.
    // With $isolateLatin every English run is kept left-to-right too, so mixed lines read in the right order.
    $sshText = function (string $text, bool $isolateLatin = false): string {
        $pattern = $isolateLatin
            ? '/(`[^`]+`|[A-Za-z][A-Za-z0-9 .,:\/×+\-=&%…→]*[A-Za-z0-9])/u'
            : '/(`[^`]+`)/u';
        $html = '';
        foreach (preg_split($pattern, $text, -1, PREG_SPLIT_DELIM_CAPTURE) as $index => $part) {
            if ($index % 2 === 0) {
                $html .= e($part);

                continue;
            }
            $isCode = str_starts_with($part, '`');
            $html .= '<bdi dir="ltr"'.($isCode ? ' class="ssh-en"' : '').'>'.e(trim($part, '`')).'</bdi>';
        }

        return $html;
    };
@endphp

<style>
    .ssh-scrim { position: fixed; inset: 0; z-index: 60; background: rgba(0, 0, 0, .32); }
    .ssh-wrap { position: fixed; inset: 0; z-index: 61; display: flex; align-items: center; justify-content: center; padding: 16px; }
    .ssh-box { width: 100%; max-width: 720px; max-height: calc(100vh - 32px); display: flex; flex-direction: column; overflow: hidden; border-radius: 18px; background: #fff; box-shadow: 0 24px 64px rgba(0, 0, 0, .22); font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", system-ui, "Segoe UI", Roboto, sans-serif; }
    .ssh-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 16px 16px 10px 20px; }
    .ssh-head h3 { margin: 0; font-size: 20px; font-weight: 600; letter-spacing: -.02em; color: #1d1d1f; }
    .ssh-close { display: inline-grid; place-items: center; width: 30px; height: 30px; flex: none; border: 0; border-radius: 50%; background: #e8e8ed; color: #1d1d1f; cursor: pointer; transition: transform 160ms cubic-bezier(.23, 1, .32, 1); }
    .ssh-close:active { transform: scale(.94); }
    .ssh-close:focus-visible, .ssh-chip:focus-visible, .ssh-topic:focus-visible { outline: 2px solid #0071e3; outline-offset: 2px; }
    .ssh-chips { display: flex; align-items: center; gap: 6px; padding: 4px 16px 12px 20px; overflow-x: auto; scrollbar-width: none; }
    .ssh-chips::-webkit-scrollbar { display: none; }
    .ssh-chip { flex: none; padding: 5px 11px; border: 0; border-radius: 980px; background: rgba(118, 118, 128, .12); color: #1d1d1f; font-size: 12.5px; font-weight: 500; line-height: 1.7; cursor: pointer; white-space: nowrap; }
    .ssh-chip[aria-pressed="true"] { background: #1d1d1f; color: #fff; }
    .ssh-body { overflow-y: auto; padding: 6px 24px 26px; border-top: 1px solid rgba(60, 60, 67, .12); }
    .ssh-body h4 { margin: 16px 0 8px; font-size: 19px; font-weight: 600; color: #1d1d1f; }
    .ssh-body ul { margin: 0; padding: 0; list-style: none; }
    .ssh-body li { position: relative; padding: 9px 20px 9px 0; font-size: 16px; line-height: 1.75; color: #3a3a3c; }
    .ssh-body li::before { content: ""; position: absolute; right: 2px; top: 17px; width: 6px; height: 6px; border-radius: 50%; background: #0071e3; }
    .ssh-body li + li { border-top: 1px solid rgba(60, 60, 67, .08); }
    .ssh-topics { display: grid; gap: 8px; margin-top: 14px; }
    .ssh-topic { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 12px 14px; border: 0; border-radius: 12px; background: #f5f5f7; color: #1d1d1f; font-size: 15px; text-align: right; cursor: pointer; transition: background-color 160ms ease; }
    @media (hover: hover) and (pointer: fine) { .ssh-topic:hover { background: #ebebf0; } .ssh-chip:hover { background: rgba(118, 118, 128, .2); } .ssh-chip[aria-pressed="true"]:hover { background: #1d1d1f; } }
    .ssh-topic svg { width: 16px; height: 16px; color: #86868b; transform: scaleX(-1); }
    .ssh-rtl { direction: rtl; font-family: "Noto Nastaliq Urdu", "Jameel Noori Nastaleeq", -apple-system, system-ui, sans-serif; }
    .ssh-chip, .ssh-topic { font-family: inherit; }
    .ssh-body h5 { margin: 22px 0 6px; padding-top: 14px; border-top: 1px solid rgba(60, 60, 67, .12); font-size: 17px; font-weight: 600; color: #0369a1; }
    .ssh-steps { margin: 0; padding: 0; list-style: none; counter-reset: ssh-step; }
    .ssh-body .ssh-steps li { counter-increment: ssh-step; padding-right: 38px; }
    .ssh-body .ssh-steps li::before { content: counter(ssh-step); top: 12px; right: 0; display: grid; place-items: center; width: 26px; height: 26px; border-radius: 50%; background: #e0f2fe; color: #0369a1; font: 600 13px/1 -apple-system, system-ui, sans-serif; }
    .ssh-flow { display: flex; flex-wrap: wrap; align-items: stretch; gap: 8px; margin: 10px 0 4px; }
    .ssh-flow-box { flex: 1 1 150px; padding: 10px 12px; border-radius: 12px; background: #f0f9ff; border: 1px solid #bae6fd; }
    .ssh-flow-box b { display: block; font-size: 15px; color: #0c4a6e; }
    .ssh-flow-box span { display: block; margin-top: 2px; font-size: 13.5px; line-height: 1.7; color: #3a3a3c; }
    .ssh-flow-box small { display: inline-grid; place-items: center; width: 20px; height: 20px; margin-left: 6px; border-radius: 50%; background: #0369a1; color: #fff; font: 600 11px/1 -apple-system, system-ui, sans-serif; }
    .ssh-code { direction: ltr; text-align: left; margin: 10px 0 0; padding: 12px 14px; border-radius: 12px; background: #1d1d1f; color: #f5f5f7; font: 13px/1.8 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; white-space: pre-wrap; }
    .ssh-body bdi { unicode-bidi: isolate; }
    .ssh-body bdi:not(.ssh-en) { white-space: nowrap; }
    .ssh-en { font-family: -apple-system, BlinkMacSystemFont, "SF Pro Text", system-ui, "Segoe UI", Roboto, sans-serif; font-size: .92em; color: #0c4a6e; }
    [data-help-topic="bottles"] li, [data-help-topic="rates"] li { line-height: 2.15; }
    [data-help-topic="bottles"] .ssh-steps li::before, [data-help-topic="rates"] .ssh-steps li::before { top: 15px; }
    @media (max-width: 640px) {
        .ssh-wrap { padding: 0; align-items: flex-end; }
        .ssh-box { max-width: none; max-height: 88vh; border-radius: 18px 18px 0 0; padding-bottom: env(safe-area-inset-bottom); }
    }
    @media (prefers-reduced-motion: reduce) { .ssh-close { transition: none; } }
    @media print { .ssh-root { display: none !important; } }
</style>

<div class="ssh-root no-print" x-data="{ open: false, topic: 'index', topics: @js(array_map(fn ($t) => $t['title'], $ssHelpTopics)) }"
    x-on:ss-help.window="topic = 'index'; open = true; $nextTick(() => $refs.close.focus())"
    x-on:ss-help-section.window="topic = $event.detail.section in topics ? $event.detail.section : 'index'; open = true; $nextTick(() => $refs.close.focus())"
    x-on:keydown.escape.window="open = false">
    <div x-show="open" x-cloak class="ssh-scrim" @click="open = false"
        x-transition:enter="duration-200 ease-out" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
        x-transition:leave="duration-150 ease-out" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"></div>
    <div x-show="open" x-cloak class="ssh-wrap" role="dialog" aria-modal="true" aria-labelledby="ssh-title" @click.self="open = false"
        x-transition:enter="duration-200 [transition-timing-function:cubic-bezier(.23,1,.32,1)]" x-transition:enter-start="opacity-0 translate-y-2 scale-[.97]" x-transition:enter-end="opacity-100 translate-y-0 scale-100"
        x-transition:leave="duration-150 ease-out" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0">
        <div class="ssh-box" x-trap.noscroll="open">
            <div class="ssh-head">
                <h3 id="ssh-title" x-text="topic === 'index' ? 'Help: Sales Settlement' : 'Help'">Help: Sales Settlement</h3>
                <button type="button" class="ssh-close" x-ref="close" @click="open = false" aria-label="Close help">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18" /></svg>
                </button>
            </div>
            <div class="ssh-chips ssh-rtl" role="group" aria-label="Help topics">
                @foreach ($ssHelpTopics as $key => $topicHelp)
                    <button type="button" class="ssh-chip" :aria-pressed="topic === @js($key) ? 'true' : 'false'" @click="topic = @js($key)">{{ $topicHelp['title'] }}</button>
                @endforeach
            </div>
            <div class="ssh-body ssh-rtl">
                <div x-show="topic === 'index'">
                    <h4>کس حصے کے بارے میں جاننا ہے؟</h4>
                    <div class="ssh-topics">
                        @foreach ($ssHelpTopics as $key => $topicHelp)
                            <button type="button" class="ssh-topic" @click="topic = @js($key)">
                                <span>{{ $topicHelp['title'] }}</span>
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" /></svg>
                            </button>
                        @endforeach
                    </div>
                </div>
                @foreach ($ssHelpTopics as $key => $topicHelp)
                    <section x-show="topic === @js($key)" x-cloak data-help-topic="{{ $key }}">
                        <h4>{{ $topicHelp['title'] }}</h4>
                        <ul>
                            @foreach ($topicHelp['lines'] as $line)
                                <li>{!! $sshText($line, isset($topicHelp['blocks'])) !!}</li>
                            @endforeach
                        </ul>
                        @foreach ($topicHelp['blocks'] ?? [] as $block)
                            <h5>{{ $block['heading'] }}</h5>
                            @isset($block['flow'])
                                <div class="ssh-flow">
                                    @foreach ($block['flow'] as [$flowTitle, $flowText])
                                        <div class="ssh-flow-box"><b><small>{{ $loop->iteration }}</small>{{ $flowTitle }}</b><span>{!! $sshText($flowText, true) !!}</span></div>
                                    @endforeach
                                </div>
                            @endisset
                            @isset($block['steps'])
                                <ol class="ssh-steps">
                                    @foreach ($block['steps'] as $step)
                                        <li>{!! $sshText($step, true) !!}</li>
                                    @endforeach
                                </ol>
                            @endisset
                            @isset($block['lines'])
                                <ul>
                                    @foreach ($block['lines'] as $line)
                                        <li>{!! $sshText($line, true) !!}</li>
                                    @endforeach
                                </ul>
                            @endisset
                            @isset($block['code'])
                                <pre class="ssh-code">{{ implode("\n", $block['code']) }}</pre>
                            @endisset
                        @endforeach
                    </section>
                @endforeach
            </div>
        </div>
    </div>
</div>
