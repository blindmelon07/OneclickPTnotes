<?php

namespace App\Models;

use Database\Factories\PlanOfCareSheetFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * The client's itemized one-page plan of care sheet: the treatments ordered
 * under each CPT code, with the blanks filled in and the options circled.
 *
 * sections() is the whole sheet. The edit form, the validation rules and the
 * PDF are all built from it, so an item is added or reworded only there.
 *
 * @phpstan-type SheetPart array{type: 'text'|'blank'|'choice', text?: string, name?: string, options?: array<int, string>, multiple?: bool}
 */
#[Fillable(['created_by', 'patient_name', 'md_diagnosis', 'pt_diagnosis', 'data'])]
class PlanOfCareSheet extends Model
{
    /** @use HasFactory<PlanOfCareSheetFactory> */
    use HasFactory, LogsActivity;

    /**
     * Blanks that hold a short amount or colour, rather than a body part or a note.
     */
    private const SHORT_BLANKS = [
        'mins', 'sh', 'reps', 'lbs', 'color', 'level', 'rounds', 'intensity', 'watts', 'grade',
        'pulling_mins', 'pushing_mins', 'ext_rot_mins', 'int_rot_mins',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'data' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return array<int, string>
     */
    public static function payerTypes(): array
    {
        return ['WORK COMP', 'HMO', 'PPO', 'PI', 'MEDICARE'];
    }

    /**
     * Every line of the sheet, in printed order. In a template `{name}` is a
     * blank, `[name:a|b]` a pick-one choice and `[name*:a|b]` a pick-any
     * choice. `wide` lines print across both columns.
     *
     * @return array<string, array{title: string, items: array<string, array{label: string, template: string, wide?: bool}>}>
     */
    public static function sections(): array
    {
        $shuttleBalance = "[drills*:go up/down x8'|partial squats both LE x10sh x8'|alternate single leg stand x10sh 8'] {note}";

        return [
            'therapeutic_exercises' => [
                'title' => 'Therapeutic exercises (stretching / strengthening) - 97110',
                'items' => [
                    'ube' => ['label' => 'UBE', 'template' => '{mins} mins [side:R|L] [pace*:as tolerated|rock back & forth]'],
                    'shoulder_pulley' => ['label' => 'Sh. Pulley', 'template' => 'x {sh} sh, x {mins} mins [side:R|L] [pace*:as tolerated]'],
                    'dumbbell' => ['label' => 'DB', 'template' => "{lbs} lbs Action: {action} [duration:8'|10'|12'|15'|as tol]"],
                    'calliet_neck' => ['label' => 'Calliet Neck', 'template' => 'x {sh} sh, x {reps} reps, all planes'],
                    'web' => ['label' => 'Web', 'template' => 'color {color} x {mins} mins [side:R|L|both]'],
                    'wfe' => ['label' => 'WFE', 'template' => 'x {sh} sh, x {reps} reps {note}'],
                    'd_flex' => ['label' => 'D-flex', 'template' => 'color {color} x {mins} mins [side:R|L|both]'],
                    'mckenzie' => ['label' => 'McKenzie', 'template' => 'x {sh} sh, x {reps} reps {note}'],
                    't_bar' => ['label' => 'T-Bar', 'template' => 'color {color} x {mins} mins [side:R|L|both]'],
                    'ankle_weight' => ['label' => 'AW', 'template' => '{lbs} lbs Action: {action}'],
                    't_putty' => ['label' => 'T-Putty', 'template' => 'color {color} x {mins} mins [side:R|L|both]'],
                    'bridging' => ['label' => 'Bridging', 'template' => 'x {sh} sh, x {mins} mins'],
                    'wand' => ['label' => 'Wand', 'template' => 'x {sh} sh, x {mins} mins [side:R|L|both] [pace*:as tolerated]'],
                    'kegels' => ['label' => "Kegel's", 'template' => 'x {sh} sh, x {mins} mins'],
                    'hand_grip' => ['label' => 'Hand Grip', 'template' => 'x {sh} sh x {mins} mins [side:R|L|both]'],
                    'dorsiflexion' => ['label' => 'Dorsiflexion', 'template' => 'x {sh} sh, x {mins} mins [side:R|L] [pace*:as tolerated]'],
                    'recumbent_bike' => ['label' => 'Recumbent Bike', 'template' => '{mins} mins [pace*:as tolerated|rock back & forth]'],
                    'baps' => ['label' => 'BAPS', 'template' => 'x {sh} sh, x {mins} mins [side:R|L] [pace*:as tolerated]'],
                    'elliptical' => ['label' => 'Elliptical', 'template' => "[duration:8'|10'|12'|15'|25'|as tolerated] [pace*:rock back & forth]"],
                    'hydraulic_squeeze' => ['label' => 'Hydraulic squeeze', 'template' => 'x {lbs} lbs, x {sh} sh {mins} mins'],
                    'spinner' => ['label' => 'Spinner', 'template' => '{note}'],
                    'digital_extension' => ['label' => 'Rubber for Digital extension', 'template' => 'x {sh} sh, x {mins} mins [side:R|L|both]'],
                    'ultraslide' => ['label' => 'Ultraslide', 'template' => 'start at level {level} side to side x {mins} mins {note}'],
                    'standing_hip_flexion' => ['label' => 'Standing hip flexion with AW', 'template' => 'x {lbs} lbs, x {mins} mins [side:R|L|both]'],
                    'therapeutic_exercises_other' => ['label' => 'Others', 'template' => '{note}', 'wide' => true],
                ],
            ],
            'therapeutic_activities' => [
                'title' => 'Therapeutic activities (lifting, bending, squatting, transfers, etc.) - 97530',
                'items' => [
                    'theraball' => ['label' => 'Theraball', 'template' => 'color {color} x {mins} mins [pace*:as tolerated]'],
                    'sit_stand' => ['label' => 'Sit/Stand', 'template' => 'x {mins} mins [pace*:as tolerated]'],
                    'theraband' => ['label' => 'Theraband', 'template' => 'color {color} [side:R|L|both] Pulling x10 sh, x {pulling_mins} mins | Pushing x10 sh, x {pushing_mins} mins | Ext Rot x10 sh, x {ext_rot_mins} mins | Int Rot x10 sh, x {int_rot_mins} mins', 'wide' => true],
                    'wall_squats' => ['label' => 'Wall squats', 'template' => 'x {sh} sh x {mins} mins'],
                    'activity_steps' => ['label' => 'Step up/down', 'template' => 'x {mins} mins [pace*:as tolerated]'],
                    'thigh_adductor' => ['label' => 'Thigh Adductor', 'template' => 'x {sh} sh x {mins} mins'],
                    'activity_bfr' => ['label' => 'BFR', 'template' => 'on {area} x {note}'],
                    'thigh_abductor' => ['label' => 'Thigh Abductor w/ theraband', 'template' => 'x {sh} sh x {mins} mins'],
                    'blocks_stack' => ['label' => 'Blocks Stack', 'template' => 'x {mins} mins'],
                    'functional_hand' => ['label' => 'Functional Hand Exercise/Coordination', 'template' => 'x 10 reps, all divisions, x {mins} mins [side:R|L|both]', 'wide' => true],
                    'work_conditioning' => ['label' => 'Work conditioning/hardening', 'template' => 'x 10 reps, all divisions, x {mins} mins [side:R|L|both]', 'wide' => true],
                    'seated_foot_slides' => ['label' => 'Seated foot slides flex/ext with Theratube', 'template' => 'x {mins} mins', 'wide' => true],
                    'activity_shuttle_balance' => ['label' => 'Shuttle Balance', 'template' => $shuttleBalance, 'wide' => true],
                    'therapeutic_activities_other' => ['label' => 'Others', 'template' => '{note}', 'wide' => true],
                ],
            ],
            'gait_training' => [
                'title' => 'Gait / transfer trng, stair trng (use of assistive device/prosthesis trng) - 97116',
                'items' => [
                    'gait_steps' => ['label' => 'Step up/down', 'template' => 'x {mins} mins [pace*:as tolerated]'],
                    'gait_trng' => ['label' => 'Gait trng', 'template' => 'assistive device use: {device} x {rounds} rds. Gaitbelt? [gaitbelt:Yes|No]'],
                    'march_in_place' => ['label' => 'March in place', 'template' => 'x {mins} mins, x {lbs} lbs AW [pace*:as tolerated]'],
                    'treadmill' => ['label' => 'Treadmill', 'template' => 'x {mins} mins [pace*:as tolerated|focus heel-toe technique]'],
                    'stairmaster' => ['label' => 'Stairmaster', 'template' => 'x {mins} mins [pace*:as tolerated]'],
                    'gait_training_other' => ['label' => 'Others', 'template' => '{note}'],
                ],
            ],
            'neuromuscular_reeducation' => [
                'title' => 'Neuromuscular reeducation (sitting/standing / balance tol. exercises) - 97112',
                'items' => [
                    'baps_board' => ['label' => 'BAPS board', 'template' => '[legs:1-leg|2-legs] x {mins} mins [pace*:as tolerated]'],
                    'balance_tolerance' => ['label' => 'S/B tol exer', 'template' => '{exercise} x {reps} reps x {note}'],
                    'neuro_shuttle_balance' => ['label' => 'Shuttle Balance', 'template' => $shuttleBalance, 'wide' => true],
                    'neuro_bfr' => ['label' => 'BFR', 'template' => 'on {area} x {note}'],
                    'kt_taping' => ['label' => 'KT-Taping', 'template' => 'on {area}'],
                    'neuromuscular_reeducation_other' => ['label' => 'Others', 'template' => '{note}', 'wide' => true],
                ],
            ],
            'postural_training' => [
                'title' => 'Postural training',
                'items' => [
                    'posture' => ['label' => 'Posture', 'template' => '[positions*:Sitting|Standing|Walking]', 'wide' => true],
                ],
            ],
            'modalities' => [
                'title' => 'Modalities',
                'items' => [
                    'pwb' => ['label' => 'PWB (97018)', 'template' => 'on {area} x 7 dips x {mins} mins'],
                    'es' => ['label' => 'ES (G0283)', 'template' => 'on {area} x {mins} mins, w/ [pack:HP|CP]'],
                    'us' => ['label' => 'US (97035)', 'template' => 'on {area} x {intensity} w/cm² x {mins} mins'],
                    'tens' => ['label' => 'TENS (G0283)', 'template' => 'on {area} x 15 mins, w/ [pack:HP|CP]'],
                    'gameready' => ['label' => 'Gameready', 'template' => 'on {area} x {mins} mins'],
                    'laser' => ['label' => 'LASER', 'template' => 'on {area} x {watts} Watts x {mins} mins'],
                ],
            ],
            'manual_therapy' => [
                'title' => 'Manual therapy - 97140',
                'items' => [
                    'stm_mfr' => ['label' => 'STM/MFR', 'template' => 'on {area}'],
                    'joint_mobilization' => ['label' => 'Jt. Mob', 'template' => 'on {area} Gr. {grade}'],
                    'pnf' => ['label' => 'PNF Technique', 'template' => 'on {area} [patterns*:D1F|D2F|D1E|D2E]'],
                    'iastm' => ['label' => 'IASTM', 'template' => 'on {area}'],
                    'manual_therapy_other' => ['label' => 'Others', 'template' => '{note}', 'wide' => true],
                ],
            ],
        ];
    }

    /**
     * Fixed — printed at the foot of every sheet, never editable.
     *
     * @return array<int, string>
     */
    public static function fixedLines(): array
    {
        return [
            'ADL and self care training - 97535',
            'Instructions on home exercise program and independent symptom mgt',
        ];
    }

    /**
     * Every item on the sheet, keyed as it is stored.
     *
     * @return array<string, array{label: string, template: string, wide?: bool}>
     */
    public static function items(): array
    {
        return array_merge(...array_values(array_column(self::sections(), 'items')));
    }

    /**
     * A template split into its text, blanks and choices, in order.
     *
     * @return array<int, SheetPart>
     */
    public static function parts(string $template): array
    {
        $pieces = preg_split('/(\{\w+\}|\[\w+\*?:[^\]]+\])/', $template, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $parts = [];

        foreach ($pieces as $piece) {
            if (preg_match('/^\{(\w+)\}$/', $piece, $matches)) {
                $parts[] = ['type' => 'blank', 'name' => $matches[1]];
            } elseif (preg_match('/^\[(\w+)(\*?):(.+)\]$/', $piece, $matches)) {
                $parts[] = ['type' => 'choice', 'name' => $matches[1], 'multiple' => $matches[2] === '*', 'options' => explode('|', $matches[3])];
            } elseif (trim($piece) !== '') {
                $parts[] = ['type' => 'text', 'text' => trim($piece)];
            }
        }

        return $parts;
    }

    public static function isShortBlank(string $name): bool
    {
        return in_array($name, self::SHORT_BLANKS, true);
    }

    /**
     * An empty sheet: the patient header, then every item unticked.
     *
     * @return array<string, mixed>
     */
    public static function blankData(): array
    {
        return [
            'patient_name' => '',
            'dob' => '',
            'precautions' => '',
            'md_diagnosis' => '',
            'pt_diagnosis' => '',
            'ie_date' => '',
            'payer_type' => '',
            'items' => array_map(self::blankItem(...), self::items()),
        ];
    }

    /**
     * @param  array{label: string, template: string, wide?: bool}  $item
     * @return array<string, mixed>
     */
    private static function blankItem(array $item): array
    {
        $blank = ['checked' => false];

        foreach (self::parts($item['template']) as $part) {
            if ($part['type'] !== 'text') {
                $blank[$part['name']] = ($part['multiple'] ?? false) ? [] : '';
            }
        }

        return $blank;
    }

    /**
     * The data with every unticked item emptied, so nothing typed into a line
     * that was then unticked is kept out of sight.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function withoutUntickedItems(array $data): array
    {
        foreach (self::blankData()['items'] as $key => $blank) {
            if (! ($data['items'][$key]['checked'] ?? false)) {
                $data['items'][$key] = $blank;
            }
        }

        return $data;
    }

    /**
     * The stored data merged over the blank sheet, so every key is present.
     *
     * @return array<string, mixed>
     */
    public function formData(): array
    {
        return array_replace_recursive(self::blankData(), $this->data ?? []);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['created_by', 'patient_name', 'md_diagnosis', 'pt_diagnosis', 'data'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('plan_of_care_sheet');
    }
}
