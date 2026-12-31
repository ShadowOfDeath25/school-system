<?php

namespace Database\Seeders;

use App\Enums\InstallmentGenerationMode;
use App\Enums\InstallmentScheduleType;
use App\Enums\PaymentType;
use App\Models\AcademicYear;
use App\Models\Book;
use App\Models\BookPurchase;
use App\Models\Building;
use App\Models\Classroom;
use App\Models\Exemption;
use App\Models\ExtraDue;
use App\Models\Floor;
use App\Models\Guardian;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Uniform;
use App\Models\UniformPurchase;
use App\Models\User;
use App\Services\Installment\InstallmentAllocationService;
use App\Services\Installment\InstallmentPlanService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

class InstallmentSampleSeeder extends Seeder
{
    public function run(): void
    {
        if (Guardian::where('nid', '29001011234567')->exists()) {
            $this->command?->info('InstallmentSampleSeeder already seeded — skipping.');

            return;
        }

        $activeYear = AcademicYear::active()->first() ?? AcademicYear::latest()->first();
        if (! $activeYear) {
            $this->command?->error('No academic year found.');

            return;
        }

        $year = $activeYear->name;
        $actor = User::first();
        if ($actor) {
            Auth::login($actor);
        }

        $planService = app(InstallmentPlanService::class);
        $allocationService = app(InstallmentAllocationService::class);
        $today = now()->startOfDay();

        $building = Building::firstOrCreate(['name' => 'المبنى الرئيسي']);
        $floor = Floor::firstOrCreate(['name' => 'الدور الأول', 'building_id' => $building->id]);

        $class4Ar = Classroom::firstOrCreate(
            ['name' => '4/1', 'academic_year' => $year],
            [
                'level' => 'ابتدائي',
                'grade' => 4,
                'language' => 'عربي',
                'class_number' => 1,
                'max_capacity' => 35,
                'floor_id' => $floor->id,
            ]
        );

        $class6En = Classroom::firstOrCreate(
            ['name' => '6/1', 'academic_year' => $year],
            [
                'level' => 'ابتدائي',
                'grade' => 6,
                'language' => 'لغات',
                'class_number' => 1,
                'max_capacity' => 35,
                'floor_id' => $floor->id,
            ]
        );

        $class7Ar = Classroom::firstOrCreate(
            ['name' => '1/1 إعدادي', 'academic_year' => $year],
            [
                'level' => 'اعدادي',
                'grade' => 7,
                'language' => 'عربي',
                'class_number' => 1,
                'max_capacity' => 35,
                'floor_id' => $floor->id,
            ]
        );

        $book = Book::firstOrCreate(
            ['type' => 'كتاب الصف الرابع', 'grade' => 4, 'academic_year' => $year],
            [
                'level' => 'ابتدائي',
                'language' => 'عربي',
                'semester' => 'الأول',
                'imported_quantity' => 50,
                'available_quantity' => 49,
                'buy_price' => 200,
                'price' => 350,
            ]
        );

        $uniform = Uniform::firstOrCreate(
            ['type' => 'شتوي', 'piece' => 'طقم كامل', 'size' => 'M', 'level' => 'ابتدائي', 'academic_year' => $year],
            [
                'imported_quantity' => 50,
                'available_quantity' => 49,
                'buy_price' => 300,
                'sell_price' => 450,
            ]
        );

        // ============================================================
        // Family 1: Multi-child guardian (phone: 01011112222)
        // ============================================================
        $guardian1 = $this->createGuardian(
            name: 'أحمد محمود حسن',
            nid: '29001011234567',
            phone: '01011112222',
            job: 'مهندس',
            edu: 'بكالوريوس هندسة',
        );

        // Student 1A: Monthly plan with paid, overdue+partial, due_this_week, upcoming
        $youssef = $this->createStudent($guardian1, $class4Ar, [
            'name_in_arabic' => 'يوسف',
            'name_in_english' => 'Youssef Ahmed',
            'nid' => '31601011234501',
            'birth_date' => '2016-01-01',
            'gender' => 'male',
        ]);
        BookPurchase::create([
            'book_id' => $book->id,
            'student_id' => $youssef->id,
            'quantity' => 1,
            'paid' => false,
        ]);
        ['plan' => $youssefPlan] = $planService->createPlan($youssef, [
            'academic_year' => $year,
            'schedule_type' => InstallmentScheduleType::Monthly->value,
            'generation_mode' => InstallmentGenerationMode::Count->value,
            'first_payment_date' => $today->copy()->subDays(35)->toDateString(),
            'down_payment_amount' => 600,
            'down_payment_date' => $today->copy()->subDays(40)->toDateString(),
            'grace_days' => 3,
            'notes' => 'خطة شهرية بأربعة أقساط بعد دفع المقدم',
            'installments' => [
                ['due_date' => $today->copy()->subDays(35)->toDateString(), 'amount' => 1000, 'notes' => 'القسط الأول'],
                ['due_date' => $today->copy()->subDays(10)->toDateString(), 'amount' => 1000, 'notes' => 'القسط الثاني'],
                ['due_date' => $today->copy()->addDays(3)->toDateString(), 'amount' => 1000, 'notes' => 'القسط الثالث'],
                ['due_date' => $today->copy()->addDays(33)->toDateString(), 'amount' => 1000, 'notes' => 'القسط الرابع'],
            ],
        ], $actor);
        $allocationService->collectPayment($youssefPlan, 1000, $today->copy()->subDays(34)->toDateString(), 'سداد القسط الأول');
        $allocationService->collectPayment($youssefPlan, 400, $today->copy()->subDays(8)->toDateString(), 'سداد جزئي للقسط الثاني');

        // Student 1B: Per-semester plan with due_today + mid-year drift (+600)
        $salma = $this->createStudent($guardian1, $class6En, [
            'name_in_arabic' => 'سلمى',
            'name_in_english' => 'Salma Ahmed',
            'nid' => '31405051234502',
            'birth_date' => '2014-05-05',
            'gender' => 'female',
        ]);
        Exemption::create([
            'student_id' => $salma->id,
            'type' => 'خصم أشقاء',
            'value' => 500,
        ]);
        $planService->createPlan($salma, [
            'academic_year' => $year,
            'schedule_type' => InstallmentScheduleType::PerSemester->value,
            'generation_mode' => InstallmentGenerationMode::Count->value,
            'first_payment_date' => $today->toDateString(),
            'down_payment_amount' => 750,
            'down_payment_date' => $today->copy()->subDays(15)->toDateString(),
            'grace_days' => 0,
            'notes' => 'خطة فصلية — قسط مستحق اليوم',
            'installments' => [
                ['due_date' => $today->toDateString(), 'amount' => 2500, 'notes' => 'قسط الترم الأول'],
                ['due_date' => $today->copy()->addMonths(4)->toDateString(), 'amount' => 2500, 'notes' => 'قسط الترم الثاني'],
            ],
        ], $actor);
        // Add fees after plan creation to trigger +600 drift banner
        UniformPurchase::create([
            'uniform_id' => $uniform->id,
            'student_id' => $salma->id,
            'quantity' => 1,
            'paid' => false,
        ]);
        ExtraDue::create([
            'student_id' => $salma->id,
            'academic_year' => $year,
            'value' => 150,
            'note' => 'رحلة مدرسية',
        ]);

        // Student 1C: No installment plan (for testing builder & arrears comparison)
        $this->createStudent($guardian1, $class7Ar, [
            'name_in_arabic' => 'عمر',
            'name_in_english' => 'Omar Ahmed',
            'nid' => '31309091234503',
            'birth_date' => '2013-09-09',
            'gender' => 'male',
        ]);

        // ============================================================
        // Family 2: Weekly + Within Grace + Withdrawn (phone: 01022223333)
        // ============================================================
        $guardian2 = $this->createGuardian(
            name: 'خالد إبراهيم علي',
            nid: '28505051234568',
            phone: '01022223333',
            job: 'محاسب',
            edu: 'بكالوريوس تجارة',
        );

        // Student 2A: Pre-plan payment (watermark isolation) + weekly fixed-amount plan + within_grace
        $mariam = $this->createStudent($guardian2, $class4Ar, [
            'name_in_arabic' => 'مريم',
            'name_in_english' => 'Mariam Khaled',
            'nid' => '31603031234504',
            'birth_date' => '2016-03-03',
            'gender' => 'female',
        ]);
        Payment::create([
            'academic_year' => $year,
            'type' => PaymentType::TUITION->value,
            'value' => 1250,
            'student_id' => $mariam->id,
            'level' => 'ابتدائي',
            'date' => $today->copy()->subDays(30)->toDateString(),
        ]);
        ['plan' => $mariamPlan] = $planService->createPlan($mariam, [
            'academic_year' => $year,
            'schedule_type' => InstallmentScheduleType::Weekly->value,
            'generation_mode' => InstallmentGenerationMode::FixedAmount->value,
            'first_payment_date' => $today->copy()->subDays(14)->toDateString(),
            'down_payment_amount' => 0,
            'grace_days' => 5,
            'notes' => 'خطة أسبوعية بقيمة ثابتة مع فترة سماح 5 أيام',
            'installments' => [
                ['due_date' => $today->copy()->subDays(14)->toDateString(), 'amount' => 500],
                ['due_date' => $today->copy()->subDays(2)->toDateString(), 'amount' => 500],
                ['due_date' => $today->copy()->addDays(5)->toDateString(), 'amount' => 500],
                ['due_date' => $today->copy()->addDays(12)->toDateString(), 'amount' => 500],
                ['due_date' => $today->copy()->addDays(19)->toDateString(), 'amount' => 500],
                ['due_date' => $today->copy()->addDays(26)->toDateString(), 'amount' => 500],
            ],
        ], $actor);
        $allocationService->collectPayment($mariamPlan, 500, $today->copy()->subDays(14)->toDateString(), 'سداد القسط الأسبوعي الأول');

        // Student 2B: Withdrawn student with overdue paused plan
        $karim = $this->createStudent($guardian2, $class6En, [
            'name_in_arabic' => 'كريم',
            'name_in_english' => 'Karim Khaled',
            'nid' => '31407071234505',
            'birth_date' => '2014-07-07',
            'gender' => 'male',
            'withdrawn' => true,
            'status' => 'سحب ملف',
        ]);
        $planService->createPlan($karim, [
            'academic_year' => $year,
            'schedule_type' => InstallmentScheduleType::Monthly->value,
            'generation_mode' => InstallmentGenerationMode::Count->value,
            'first_payment_date' => $today->copy()->subDays(15)->toDateString(),
            'down_payment_amount' => 0,
            'grace_days' => 0,
            'notes' => 'خطة متوقفة لطالب مسحوب ملفه',
            'installments' => [
                ['due_date' => $today->copy()->subDays(15)->toDateString(), 'amount' => 3225],
                ['due_date' => $today->copy()->addDays(30)->toDateString(), 'amount' => 3225],
            ],
        ], $actor);

        // ============================================================
        // Family 3: Compliant plan + cancelled plan history (phone: 01033334444)
        // ============================================================
        $guardian3 = $this->createGuardian(
            name: 'طارق مصطفى عبد الله',
            nid: '29208081234569',
            phone: '01033334444',
            job: 'طبيب',
            edu: 'بكالوريوس طب',
        );

        $ziad = $this->createStudent($guardian3, $class7Ar, [
            'name_in_arabic' => 'زياد',
            'name_in_english' => 'Ziad Tarek',
            'nid' => '31311111234506',
            'birth_date' => '2013-11-11',
            'gender' => 'male',
        ]);
        ['plan' => $oldPlan] = $planService->createPlan($ziad, [
            'academic_year' => $year,
            'schedule_type' => InstallmentScheduleType::PerSemester->value,
            'generation_mode' => InstallmentGenerationMode::Count->value,
            'first_payment_date' => $today->copy()->subDays(20)->toDateString(),
            'down_payment_amount' => 0,
            'grace_days' => 0,
            'notes' => 'خطة أولى ملغاة بعد دفع جزء من الرسوم',
            'installments' => [
                ['due_date' => $today->copy()->subDays(20)->toDateString(), 'amount' => 2625],
                ['due_date' => $today->copy()->addMonths(4)->toDateString(), 'amount' => 2625],
            ],
        ], $actor);
        $allocationService->collectPayment($oldPlan, 1000, $today->copy()->subDays(18)->toDateString(), 'دفعة قبل إعادة الاتفاق');
        $planService->cancelPlan($oldPlan, $actor);

        $planService->createPlan($ziad, [
            'academic_year' => $year,
            'schedule_type' => InstallmentScheduleType::Monthly->value,
            'generation_mode' => InstallmentGenerationMode::Count->value,
            'first_payment_date' => $today->copy()->addDays(10)->toDateString(),
            'down_payment_amount' => 0,
            'grace_days' => 3,
            'notes' => 'خطة بديلة منتظمة (لا توجد متأخرات)',
            'installments' => [
                ['due_date' => $today->copy()->addDays(10)->toDateString(), 'amount' => 1416.66],
                ['due_date' => $today->copy()->addDays(40)->toDateString(), 'amount' => 1416.66],
                ['due_date' => $today->copy()->addDays(70)->toDateString(), 'amount' => 1416.68],
            ],
        ], $actor);

        $this->command?->info("Seeded installment sample data for academic year {$year}.");
    }

    private function createGuardian(string $name, string $nid, string $phone, string $job, string $edu): Guardian
    {
        return Guardian::create([
            'name' => $name,
            'nid' => $nid,
            'phone_number' => $phone,
            'job' => $job,
            'edu' => $edu,
            'gender' => 'male',
            'relationship' => 'أب',
        ]);
    }

    private function createStudent(Guardian $guardian, Classroom $classroom, array $overrides): Student
    {
        $student = Student::create(array_merge([
            'language' => $classroom->language,
            'level' => $classroom->level,
            'grade' => $classroom->grade,
            'classroom_id' => $classroom->id,
            'guardian_id' => $guardian->id,
            'nationality' => 'مصري',
            'religion' => 'مسلم',
            'birth_address' => 'القاهرة',
            'status' => 'مقيد',
            'withdrawn' => false,
            'transferred_out' => false,
        ], $overrides));

        $student->parents()->attach($guardian->id);

        return $student;
    }
}
