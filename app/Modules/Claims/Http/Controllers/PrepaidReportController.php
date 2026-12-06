<?php

namespace App\Modules\Claims\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Claims\Models\PrepaidPaymentOrder;
use Illuminate\Http\Request;

class PrepaidReportController extends Controller
{
    private function getHospitalName($key)
    {
        $names = [
            'children' => 'مستشفى الأطفال',
            'women' => 'مستشفى النساء والتوليد الجامعى',
            'ain_shams' => 'مستشفى عين شمس التخصصى',
            'others' => 'باقى المستشفيات',
        ];
        if (is_numeric($key)) {
            return null;
        }
        return $names[$key] ?? $key;
    }
    public function index()
    {
        $user = auth()->user();
        if (!$user->canAccessPayments()) {
            abort(403, 'Unauthorized access');
        }

        // Fetch prepaid claims with their relationships
        $claims = \App\Modules\Claims\Models\PrepaidClaim::visibleTo(auth()->user())
            ->with(['payments', 'hospital', 'department', 'entity'])
            ->orderBy('id', 'desc')
            ->get();

        $monthsAr = ['', 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];

        $paymentOrders = [];
        foreach ($claims as $claim) {
            $cYear = $claim->claim_date?->year ?? date('Y');
            $cMonth = $claim->month;

            $claimPayments = $claim->allPayments();

            if ($claimPayments->isEmpty()) {
                $hospitalName = $claim->hospital ? $claim->hospital->name : ($this->getHospitalName($claim->hospital_id) ?? '-');
                $paymentOrders[] = (object) [
                    'id' => $claim->id,
                    'is_payment' => false,
                    'claim' => $claim,
                    'payeeHospital' => (object) ['name' => $hospitalName],
                    'department' => $claim->department ? (object) ['name' => $claim->department->name] : (object) ['name' => '-'],
                    'entity' => $claim->entity ? (object) ['name' => $claim->entity->name] : (object) ['name' => '-'],
                    'claim_number' => $claim->claim_number,
                    'amount_after_review' => $claim->reviewed_value ?? 0,
                    'amount' => 0,
                    'difference' => null,
                    'electronic_invoice_no' => $claim->electronic_invoice_no ?? '-',
                    'gp_number' => null,
                    'invoice_no' => null,
                    'due_date' => null,
                    'created_at' => $claim->created_at,
                    'invoice_count_after_review' => $claim->reviewed_value > 0 ? $claim->invoice_count : 0,
                    'rendered_year' => $cYear,
                    'rendered_month' => $cMonth . ' ' . $cYear,
                ];
            } else {
                foreach ($claimPayments as $payment) {
                    $payeeHospitalName = $payment->payeeHospital ? $payment->payeeHospital->name : ($claim->hospital ? $claim->hospital->name : ($this->getHospitalName($claim->hospital_id) ?? $this->getHospitalName($payment->payee_hospital_id) ?? '-'));
                    $paymentOrders[] = (object) [
                        'id' => $claim->id . '_' . $payment->id,
                        'is_payment' => true,
                        'claim' => $claim,
                        'payeeHospital' => (object) ['name' => $payeeHospitalName],
                        'department' => $payment->department ?? $claim->department ?? (object) ['name' => '-'],
                        'entity' => $claim->entity ? (object) ['name' => $claim->entity->name] : (object) ['name' => '-'],
                        'claim_number' => $claim->claim_number,
                        'amount_after_review' => $payment->amount_after_review ?? 0,
                        'amount' => $payment->amount ?? 0,
                        'difference' => $payment->difference,
                        'electronic_invoice_no' => $payment->electronic_invoice_no,
                        'gp_number' => $payment->gp_number,
                        'invoice_no' => $payment->invoice_no,
                        'due_date' => $payment->due_date,
                        'created_at' => $payment->created_at,
                        'invoice_count_after_review' => $payment->invoice_count_after_review ?? 0,
                        'rendered_year' => $cYear,
                        'rendered_month' => $cMonth . ' ' . $cYear,
                    ];
                }
            }
        }

        // All hospitals from DB
        $allHospitals = \App\Modules\Claims\Models\Hospital::orderBy('name')->pluck('name');

        // All Contracting Entities
        $allEntities = \App\Modules\Claims\Models\ClaimEntity::orderBy('name')->pluck('name');

        // Add virtual entities for reporting
        $allEntities->push('قوائم الانتظار');

        // Sub-departments of others hospital ("باقي المستشفيات" or "باقى المستشفيات")
        /** @var \App\Modules\Claims\Models\Hospital|null $othersHospital */
        $othersHospital = \App\Modules\Claims\Models\Hospital::where('name', 'like', '%باق%')->first();
        $othersDepartments = $othersHospital ? $othersHospital->departments()->orderBy('name')->pluck('name') : collect();

        // Entity sub-filters for report (governorates for insurance entities, types for waiting lists)
        $entitySubFilters = [
            'تأمين صحي فروع' => ['القاهرة', 'الجيزة', 'رئاسة الهيئة', 'القليوبية', 'مدينة نصر'],
            'الهيئة العامة للتأمين الصحي الشامل' => ['السويس', 'اسماعيلية', 'الأقصر', 'أسوان', 'جنوب سيناء', 'بورسعيد'],
            'قوائم الانتظار' => ['تأمين صحي فروع', 'قوائم انتظار وزارة صحة'],
        ];

        $allMonths = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];

        return view('claims::prepaid-reports.index', compact('paymentOrders', 'allHospitals', 'allMonths', 'allEntities', 'othersDepartments', 'entitySubFilters'));
    }

}
