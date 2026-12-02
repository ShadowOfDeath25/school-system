const LEVELS = [
    'رياض أطفال',
    'ابتدائي',
    'اعدادي'
];

const LANGUAGES = [
    'لغات',
    'عربي'
];

const GRADES = {
    'رياض أطفال': [
        {label: 'الأول', value: 1},
        {label: 'الثاني', value: 2},
    ],
    'ابتدائي': [
        {label: 'الاول', value: 3},
        {label: 'الثاني', value: 4},
        {label: 'الثالث', value: 5},
        {label: 'الرابع', value: 6},
        {label: 'الخامس', value: 7},
        {label: 'السادس', value: 8},
    ],
    'اعدادي': [
        {label: 'الأول', value: 9},
        {label: 'الثاني', value: 10},
        {label: 'الثالث', value: 11},
    ],
};

const GRADE_LABELS = {
    1: 'الاول رياض أطفال',
    2: 'الثاني رياض أطفال',
    3: 'الاول الابتدائي',
    4: 'الثاني الابتدائي',
    5: 'الثالث الابتدائي',
    6: 'الرابع الابتدائي',
    7: 'الخامس الابتدائي',
    8: 'السادس الابتدائي',
    9: 'الاول الاعدادي',
    10: 'الثاني الاعدادي',
    11: 'الثالث الاعدادي',
};

const FIELDS = {
    LEVEL: {
        name: 'level',
        label: 'المرحلة',
        placeholder: 'اختر المرحلة',
        type: 'select',
        required: true,
        options: LEVELS
    },
    LANGUAGE: {
        name: 'language',
        label: 'اللغة',
        placeholder: 'اختر اللغة',
        type: 'radio',
        required: true,
        options: LANGUAGES
    },
    ACADEMIC_YEAR: {
        name: 'academic_year',
        label: 'العام الدراسي',
        placeholder: 'اختر العام الدراسي',
        type: 'select',
        required: true,
        options: []
    },
    MAX_CAPACITY: {
        name: 'max_capacity',
        type: 'number',
        required: true,
        placeholder: 'الطاقة الاستيعابية',
        label: 'الطاقة الاستيعابية'
    },
    GRADE: {
        name: 'grade',
        placeholder: 'اختر الصف',
        label: 'الصف',
        type: 'select',
        required: true,
        options: (value) => ClassroomHelper.getGradeOptionsByLevel(value),
        disabled: (value) => !value,
        dependency: 'level'
    },
    LEADER: {
        name: 'leader',
        placeholder: 'رائد الفصل',
        type: 'text',
        required: false,
        label: 'رائد الفصل'
    },
    CLASSROOM: {
        name: 'classroom',
        type: 'select',
        multiple: true,
        placeholder: 'اختر الفصل',
        label: 'الفصل',
        disabled: (values) => values.some(value => !value),
        dependency: ['classroom.grade', 'classroom.level']
    }
};

export const ClassroomHelper = {
    LEVELS,
    LANGUAGES,
    GRADES,
    GRADE_LABELS,
    FIELDS,
    getGradeLabel: (grade, fallbackLevel = null) => {
        const numericGrade = Number(grade);
        if (GRADE_LABELS[numericGrade]) {
            return GRADE_LABELS[numericGrade];
        }
        if (fallbackLevel && grade !== undefined && grade !== null && grade !== '') {
            return `${fallbackLevel} - ${grade}`;
        }
        return fallbackLevel || (grade !== undefined && grade !== null && grade !== '' ? String(grade) : '-');
    },
    getGradeOptionsByLevel: (arg) => {
        let level;
        if (typeof arg === 'string') {
            level = arg;
        } else if (typeof arg === 'object' && arg !== null) {
            level = arg.LEVEL;
        }

        return GRADES[level] || [];
    },
    getAllFields: () => Object.values(FIELDS)
};