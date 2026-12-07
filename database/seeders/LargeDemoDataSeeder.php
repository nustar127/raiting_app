<?php

namespace Database\Seeders;

use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class LargeDemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $t0 = microtime(true);
        $now = now();
        $studentHash = Hash::make('Student123!');
        $teacherHash = Hash::make('Teacher123!');
        $deanHash = Hash::make('Dean1234!');
        $roleIds = Role::pluck('id', 'code')->toArray();
        $facultiesData = [
            ['Факультет компьютерного проектирования', 'ФКП'],
            ['Факультет радиотехники и электроники', 'ФРЭ'],
            ['Факультет информационных технологий', 'ФИТ'],
            ['Факультет экономики и спорта', 'ФЭС'],
            ['Инженерно-экономический факультет', 'ИЭФ'],
        ];
        DB::table('faculties')->insert(array_map(fn($f) => [
            'name' => $f[0],
            'short_name' => $f[1],
            'created_at' => $now,
            'updated_at' => $now,
        ], $facultiesData));
        $faculties = DB::table('faculties')->get()->keyBy('short_name');
        $departmentsByFaculty = [
            'ФКП' => [['ПИКС', 'Проектирования информационно-компьютерных систем'], ['ИИТ', 'Информационных и интеллектуальных технологий'], ['ВТ', 'Вычислительных технологий']],
            'ФРЭ' => [['РТС', 'Радиотехнических систем'], ['ЭТТ', 'Электроники и твердотельной техники']],
            'ФИТ' => [['ПОИТ', 'Программного обеспечения информационных технологий'], ['ИСУ', 'Информационных систем управления']],
            'ФЭС' => [['ЭКОН', 'Экономики'], ['ФИЗВОС', 'Физического воспитания и спорта']],
            'ИЭФ' => [['ЭКОНПР', 'Экономики и права'], ['МЕН', 'Менеджмента']],
        ];
        $deptsData = [];
        foreach ($departmentsByFaculty as $fs => $depts) {
            foreach ($depts as [$short, $full]) {
                $deptsData[] = ['faculty_id' => $faculties[$fs]->id, 'name' => $full, 'short_name' => $short, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        DB::table('departments')->insert($deptsData);
        $departments = DB::table('departments')->get()->keyBy('short_name');
        $groupsByFaculty = [
            'ФКП' => ['514371', '514372', '514373'],
            'ФРЭ' => ['414371', '414372', '414373'],
            'ФИТ' => ['614371', '614372', '614373'],
            'ФЭС' => ['314371', '314372', '314373'],
            'ИЭФ' => ['914371', '914372', '914373'],
        ];
        $groupsData = [];
        foreach ($groupsByFaculty as $fs => $names) {
            foreach ($names as $name) {
                $groupsData[] = ['faculty_id' => $faculties[$fs]->id, 'name' => $name, 'enrollment_year' => 2024, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        DB::table('groups')->insert($groupsData);
        $groups = DB::table('groups')->get()->keyBy('name');
        $discs = [
            ['ПИКС', 'Разработка программных приложений для бизнес-анализа', 'РППБА'],
            ['ПИКС', 'Базы данных', 'БД'],
            ['ВТ', 'Высшая математика', 'МАТ'],
            ['ЭТТ', 'Физика', 'ФИЗ'],
            ['ПОИТ', 'Объектно-ориентированное программирование', 'ООП'],
            ['ИСУ', 'Системы автоматизированного проектирования', 'САПР'],
            ['ПОИТ', 'Веб-программирование', 'ВЕБ'],
            ['ИСУ', 'Автоматизированные информационные системы', 'АИС'],
            ['ЭКОН', 'Экономика', 'ЭКОН'],
            ['ЭКОНПР', 'Философия', 'ФИЛ'],
            ['МЕН', 'Иностранный язык', 'ИНГ'],
            ['ПОИТ', 'Тестирование программного обеспечения', 'ТЕСТ'],
        ];
        DB::table('disciplines')->insert(array_map(fn($d) => [
            'department_id' => $departments[$d[0]]->id,
            'name' => $d[1],
            'code' => $d[2],
            'created_at' => $now,
            'updated_at' => $now,
        ], $discs));
        $disciplines = DB::table('disciplines')->get()->keyBy('code');
        $wts = [['Лабораторная работа', 'LAB'], ['Контрольная работа', 'TEST'], ['Коллоквиум', 'COLL'], ['Экзамен', 'EXAM'], ['Курсовая работа', 'KURS']];
        DB::table('work_types')->insert(array_map(fn($w) => ['name' => $w[0], 'code' => $w[1], 'created_at' => $now, 'updated_at' => $now], $wts));
        $workTypes = DB::table('work_types')->get()->keyBy('code');
        if (!DB::table('users')->where('login', 'admin')->exists()) {
            DB::table('users')->insert(['login' => 'admin', 'password_hash' => Hash::make('Admin123!'), 'last_name' => 'Администратор', 'first_name' => 'Системы', 'middle_name' => null, 'role_id' => $roleIds['admin'], 'is_blocked' => false, 'must_change_password' => false, 'created_at' => $now, 'updated_at' => $now]);
        }
        $deansNames = [['Сидорова', 'Анна', 'Александровна', 'ФКП'], ['Иванов', 'Пётр', 'Сергеевич', 'ФРЭ'], ['Смирнова', 'Елена', 'Владимировна', 'ФИТ'], ['Козлов', 'Андрей', 'Николаевич', 'ФЭС'], ['Морозова', 'Ольга', 'Дмитриевна', 'ИЭФ']];
        $deanUsers = [];
        foreach ($deansNames as $i => [$l, $f, $m, $fs]) {
            $login = 'dean_' . ($i + 1);
            DB::table('users')->insert(['login' => $login, 'password_hash' => $deanHash, 'last_name' => $l, 'first_name' => $f, 'middle_name' => $m, 'role_id' => $roleIds['dean'], 'is_blocked' => false, 'must_change_password' => false, 'created_at' => $now, 'updated_at' => $now]);
            $deanUsers[$login] = ['fs' => $fs];
        }
        $deanUserRows = DB::table('users')->whereIn('login', array_keys($deanUsers))->get()->keyBy('login');
        DB::table('dean_employees')->insert(array_map(fn($d, $u) => ['user_id' => $u->id, 'faculty_id' => $faculties[$d['fs']]->id, 'created_at' => $now, 'updated_at' => $now], $deanUsers, array_intersect_key($deanUserRows->toArray(), $deanUsers)));
        $teachersData = [
            ['Иванов', 'Иван', 'Иванович', 'ПИКС'],
            ['Петров', 'Пётр', 'Петрович', 'ПИКС'],
            ['Сидоров', 'Сидор', 'Сидорович', 'ПИКС'],
            ['Смирнов', 'Алексей', 'Владимирович', 'ВТ'],
            ['Кузнецов', 'Дмитрий', 'Андреевич', 'ВТ'],
            ['Попов', 'Николай', 'Игоревич', 'РТС'],
            ['Волков', 'Сергей', 'Олегович', 'РТС'],
            ['Соколов', 'Михаил', 'Юрьевич', 'ЭТТ'],
            ['Лебедев', 'Андрей', 'Викторович', 'ПОИТ'],
            ['Козлов', 'Игорь', 'Павлович', 'ПОИТ'],
            ['Новиков', 'Владимир', 'Сергеевич', 'ИСУ'],
            ['Морозов', 'Олег', 'Владимирович', 'ИСУ'],
            ['Павлов', 'Роман', 'Олегович', 'ЭКОН'],
            ['Семенов', 'Антон', 'Михайлович', 'ЭКОН'],
            ['Голубев', 'Кирилл', 'Игоревич', 'ФИЗВОС'],
            ['Виноградов', 'Максим', 'Андреевич', 'ЭКОНПР'],
            ['Богданов', 'Артём', 'Петрович', 'ЭКОНПР'],
            ['Воробьёв', 'Даниил', 'Сергеевич', 'МЕН'],
            ['Фёдоров', 'Егор', 'Алексеевич', 'МЕН'],
            ['Михайлов', 'Илья', 'Дмитриевич', 'ПОИТ'],
        ];
        $teacherUsersData = [];
        foreach ($teachersData as $i => [$l, $f, $m, $deptShort]) {
            $login = sprintf('teacher_%02d', $i + 1);
            $teacherUsersData[$login] = ['l' => $l, 'f' => $f, 'm' => $m, 'dept' => $deptShort];
            DB::table('users')->insert(['login' => $login, 'password_hash' => $teacherHash, 'last_name' => $l, 'first_name' => $f, 'middle_name' => $m, 'role_id' => $roleIds['teacher'], 'is_blocked' => false, 'must_change_password' => false, 'created_at' => $now, 'updated_at' => $now]);
        }
        $teacherUserRows = DB::table('users')->whereIn('login', array_keys($teacherUsersData))->get()->keyBy('login');
        $teachersInsert = [];
        foreach ($teacherUsersData as $login => $info) {
            $teachersInsert[] = ['user_id' => $teacherUserRows[$login]->id, 'department_id' => $departments[$info['dept']]->id, 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('teachers')->insert($teachersInsert);
        $teacherRows = DB::table('teachers')->get();
        $teacherIds = $teacherRows->pluck('id')->toArray();
        $lastNames = ['Иванов', 'Смирнов', 'Кузнецов', 'Попов', 'Васильев', 'Петров', 'Соколов', 'Михайлов', 'Новиков', 'Фёдоров', 'Морозов', 'Волков', 'Алексеев', 'Лебедев', 'Семёнов', 'Егоров', 'Павлов', 'Козлов', 'Степанов', 'Николаев'];
        $firstNames = ['Александр', 'Дмитрий', 'Максим', 'Сергей', 'Андрей', 'Алексей', 'Артём', 'Илья', 'Кирилл', 'Михаил', 'Никита', 'Матвей', 'Роман', 'Егор', 'Арсений', 'Иван', 'Денис', 'Евгений', 'Даниил', 'Тимофей'];
        $middleNames = ['Александрович', 'Дмитриевич', 'Максимович', 'Сергеевич', 'Андреевич', 'Алексеевич', 'Артёмович', 'Ильич', 'Кириллович', 'Михайлович'];
        $studentCounter = 0;
        $studentUsersData = [];
        $studentsInsert = [];
        foreach ($groupsByFaculty as $fs => $gns) {
            foreach ($gns as $gn) {
                for ($i = 0; $i < 20; $i++) {
                    $studentCounter++;
                    $login = 'student_' . str_pad((string) $studentCounter, 4, '0', STR_PAD_LEFT);
                    $ln = $lastNames[($studentCounter - 1) % count($lastNames)];
                    $fn = $firstNames[($studentCounter - 1) % count($firstNames)];
                    $mn = $middleNames[($studentCounter - 1) % count($middleNames)];
                    $studentUsersData[] = ['login' => $login, 'password_hash' => $studentHash, 'last_name' => $ln, 'first_name' => $fn, 'middle_name' => $mn, 'role_id' => $roleIds['student'], 'is_blocked' => false, 'must_change_password' => false, 'created_at' => $now, 'updated_at' => $now];
                    $studentsInsert[] = ['group_name' => $gn, 'login' => $login, 'record_book_number' => '1' . str_pad((string) $studentCounter, 6, '0', STR_PAD_LEFT)];
                }
            }
        }
        foreach (array_chunk($studentUsersData, 100) as $chunk) DB::table('users')->insert($chunk);
        $studentUsers = DB::table('users')->whereIn('login', array_column($studentUsersData, 'login'))->get()->keyBy('login');
        $studentsFinal = array_map(fn($s) => ['user_id' => $studentUsers[$s['login']]->id, 'group_id' => $groups[$s['group_name']]->id, 'record_book_number' => $s['record_book_number'], 'status' => 'active', 'created_at' => $now, 'updated_at' => $now], $studentsInsert);
        foreach (array_chunk($studentsFinal, 100) as $chunk) DB::table('students')->insert($chunk);
        $students = DB::table('students')->get()->keyBy('record_book_number');
        $periodsData = [];
        foreach ($faculties as $fs => $fac) {
            foreach (
                [
                    ['Осенний семестр 2025/2026', 2025, 1, '2025-09-01', '2025-12-31', [1, 2, 3, 4], 'closed'],
                    ['Весенний семестр 2025/2026', 2025, 2, '2026-02-01', '2026-06-30', [1, 2, 3, 4], 'closed'],
                    ['Осенний семестр 2026/2027', 2026, 1, '2026-09-01', '2026-12-31', [2, 3, 4, 5], 'open'],
                ] as [$n, $y, $s, $sd, $ed, $cr, $st]
            ) {
                $periodsData[] = ['faculty_id' => $fac->id, 'name' => $n, 'academic_year' => $y, 'semester' => $s, 'start_date' => $sd, 'end_date' => $ed, 'courses' => json_encode($cr), 'status' => $st, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        DB::table('rating_periods')->insert($periodsData);
        $periodsByKey = [];
        foreach (DB::table('rating_periods')->get() as $p) {
            $periodsByKey["{$p->faculty_id}_{$p->academic_year}_{$p->semester}"] = $p;
        }
        $semMap = ['2025_1' => ['course' => 2, 'sem' => 3], '2025_2' => ['course' => 2, 'sem' => 4], '2026_1' => ['course' => 3, 'sem' => 5]];
        $discCodes = $disciplines->keys()->toArray();
        $curriculaInsert = [];
        $curriculaMeta = [];
        foreach ($groupsByFaculty as $fs => $gns) {
            foreach ($gns as $gn) {
                foreach ($semMap as $pk => $info) {
                    $picked = (array) array_rand(array_flip($discCodes), 3);
                    foreach ($picked as $dc) {
                        $curriculaInsert[] = ['discipline_id' => $disciplines[$dc]->id, 'group_id' => $groups[$gn]->id, 'course_number' => $info['course'], 'semester_number' => $info['sem'], 'created_at' => $now, 'updated_at' => $now];
                        $curriculaMeta[] = ['disc_code' => $dc, 'group_name' => $gn, 'faculty' => $fs, 'period_key' => $pk];
                    }
                }
            }
        }
        foreach (array_chunk($curriculaInsert, 100) as $chunk) DB::table('curricula')->insert($chunk);
        $allCurricula = DB::table('curricula')->get();
        $curriculaByKey = [];
        foreach ($allCurricula as $c) {
            $key = "{$c->group_id}_{$c->discipline_id}_{$c->semester_number}";
            $curriculaByKey[$key] = $c;
        }
        $modulesInsert = [];
        foreach ($curriculaMeta as $cm) {
            $currId = $curriculaByKey["{$groups[$cm['group_name']]->id}_{$disciplines[$cm['disc_code']]->id}_{$semMap[$cm['period_key']]['sem']}"]->id ?? null;
            if (!$currId) continue;
            for ($i = 1; $i <= 2; $i++) {
                $modulesInsert[] = ['curriculum_id' => $currId, 'name' => "Модуль {$i}", 'order_number' => $i, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        foreach (array_chunk($modulesInsert, 200) as $chunk) DB::table('modules')->insert($chunk);

        $allModules = DB::table('modules')->get();
        $modulesByCurr = [];
        foreach ($allModules as $m) $modulesByCurr[$m->curriculum_id][] = $m;
        $weightsInsert = [];
        foreach ($curriculaMeta as $cm) {
            $groupId = $groups[$cm['group_name']]->id;
            $discId = $disciplines[$cm['disc_code']]->id;
            $semNum = $semMap[$cm['period_key']]['sem'];
            $currKey = "{$groupId}_{$discId}_{$semNum}";
            $currId = $curriculaByKey[$currKey]->id ?? null;
            if (!$currId) continue;

            $facultyId = $faculties[$cm['faculty']]->id;
            [$y, $s] = explode('_', $cm['period_key']);
            $periodKey = "{$facultyId}_{$y}_{$s}";
            $period = $periodsByKey[$periodKey] ?? null;
            if (!$period) continue;
            foreach ($modulesByCurr[$currId] as $m) {
                $weightsInsert[] = ['period_id' => $period->id, 'curriculum_id' => $currId, 'level' => 'module', 'module_id' => $m->id, 'work_type_id' => null, 'weight_value' => 0.5, 'deadline_date' => null, 'approved_by' => null, 'approved_at' => null, 'created_at' => $now, 'updated_at' => $now];
                $weightsInsert[] = ['period_id' => $period->id, 'curriculum_id' => $currId, 'level' => 'work', 'module_id' => $m->id, 'work_type_id' => $workTypes['LAB']->id, 'weight_value' => 0.6, 'deadline_date' => $period->start_date, 'approved_by' => null, 'approved_at' => null, 'created_at' => $now, 'updated_at' => $now];
                $weightsInsert[] = ['period_id' => $period->id, 'curriculum_id' => $currId, 'level' => 'work', 'module_id' => $m->id, 'work_type_id' => $workTypes['TEST']->id, 'weight_value' => 0.4, 'deadline_date' => $period->start_date, 'approved_by' => null, 'approved_at' => null, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        foreach (array_chunk($weightsInsert, 500) as $chunk) DB::table('weight_coefficients')->insert($chunk);
        $assignInsert = [];
        $assignedKeys = [];
        foreach ($curriculaMeta as $idx => $cm) {
            $currId = $curriculaByKey["{$groups[$cm['group_name']]->id}_{$disciplines[$cm['disc_code']]->id}_{$semMap[$cm['period_key']]['sem']}"]->id ?? null;
            if (!$currId) continue;
            [$y, $s] = explode('_', $cm['period_key']);
            $period = $periodsByKey["{$faculties[$cm['faculty']]->id}_{$y}_{$s}"] ?? null;
            if (!$period) continue;
            $key = "{$currId}_{$period->id}";
            if (isset($assignedKeys[$key])) continue;
            $tId = $teacherIds[$idx % count($teacherIds)];
            $assignInsert[] = ['teacher_id' => $tId, 'curriculum_id' => $currId, 'period_id' => $period->id, 'created_at' => $now, 'updated_at' => $now];
            $assignedKeys[$key] = true;
        }
        foreach (array_chunk($assignInsert, 200) as $chunk) DB::table('teacher_assignments')->insert($chunk);
        $assignmentMap = [];
        foreach (DB::table('teacher_assignments')->get() as $a) {
            $assignmentMap["{$a->curriculum_id}_{$a->period_id}"] = $a->teacher_id;
        }
        $gradesInsert = [];
        $studentsByGroup = [];
        foreach ($students as $s) $studentsByGroup[$s->group_id][] = $s;
        $curriculaByGroup = [];
        foreach ($allCurricula as $c) $curriculaByGroup[$c->group_id][] = $c;
        $currPeriodMap = [];
        foreach ($curriculaMeta as $cm) {
            $currId = $curriculaByKey["{$groups[$cm['group_name']]->id}_{$disciplines[$cm['disc_code']]->id}_{$semMap[$cm['period_key']]['sem']}"]->id ?? null;
            if (!$currId) continue;
            [$y, $s] = explode('_', $cm['period_key']);
            $period = $periodsByKey["{$faculties[$cm['faculty']]->id}_{$y}_{$s}"] ?? null;
            if ($period) $currPeriodMap[$currId] = $period;
        }

        foreach ($students as $s) {
            foreach ($curriculaByGroup[$s->group_id] ?? [] as $c) {
                $period = $currPeriodMap[$c->id] ?? null;
                if (!$period) continue;
                $teacherId = $assignmentMap["{$c->id}_{$period->id}"] ?? null;
                if (!$teacherId) continue;
                $mods = $modulesByCurr[$c->id] ?? [];
                foreach ($mods as $m) {
                    foreach (['LAB' => 1, 'TEST' => 0] as $wtCode => $isLate) {
                        if (mt_rand(1, 100) <= 95) {
                            $gradesInsert[] = [
                                'student_id' => $s->id,
                                'module_id' => $m->id,
                                'work_type_id' => $workTypes[$wtCode]->id,
                                'teacher_id' => $teacherId,
                                'period_id' => $period->id,
                                'value' => mt_rand(4, 10),
                                'date_assigned' => substr((string) $period->start_date, 0, 10),
                                'weeks_late' => $isLate ? mt_rand(0, 3) : 0,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                    }
                }
            }
        }
        foreach (array_chunk($gradesInsert, 1000) as $chunk) DB::table('grades')->insert($chunk);
        $this->command->info('Grades inserted: ' . count($gradesInsert));
        $this->command->info('Computing ratings...');

        DB::statement("
            INSERT INTO module_ratings (student_id, module_id, period_id, calculated_value, calculated_at, created_at, updated_at)
            SELECT g.student_id, g.module_id, g.period_id,
                LEAST(ROUND(SUM(g.value * COALESCE(w.weight_value, 1.0) * GREATEST(0.5, 1.0 - 0.1 * g.weeks_late)) / NULLIF(SUM(COALESCE(w.weight_value, 1.0)), 0) * 9.0, 4), 90.0),
                NOW(), NOW(), NOW()
            FROM grades g
            LEFT JOIN weight_coefficients w ON w.period_id = g.period_id AND w.module_id = g.module_id AND w.work_type_id = g.work_type_id AND w.level = 'work'
            GROUP BY g.student_id, g.module_id, g.period_id
        ");

        DB::statement("
            INSERT INTO final_ratings (student_id, curriculum_id, period_id, calculated_value, is_admitted, calculated_at, created_at, updated_at)
            SELECT mr.student_id, c.id, mr.period_id,
                LEAST(ROUND(SUM(mr.calculated_value * COALESCE(w.weight_value, 1.0)) / NULLIF(SUM(COALESCE(w.weight_value, 1.0)), 0), 4), 90.0),
                CASE WHEN MIN(mr.calculated_value) > 0 THEN true ELSE false END,
                NOW(), NOW(), NOW()
            FROM module_ratings mr
            JOIN modules m ON m.id = mr.module_id
            JOIN curricula c ON c.id = m.curriculum_id
            LEFT JOIN weight_coefficients w ON w.period_id = mr.period_id AND w.curriculum_id = c.id AND w.module_id = m.id AND w.level = 'module'
            GROUP BY mr.student_id, c.id, mr.period_id
        ");

        DB::statement("
            INSERT INTO cumulative_ratings (student_id, period_id, calculated_value, disciplines_count, calculated_at, created_at, updated_at)
            SELECT student_id, period_id, LEAST(ROUND(AVG(calculated_value), 4), 90.0), COUNT(DISTINCT curriculum_id), NOW(), NOW(), NOW()
            FROM final_ratings
            GROUP BY student_id, period_id
        ");
        $actions = ['auth.login', 'auth.logout', 'auth.login_failed', 'grade.created', 'grade.updated', 'user.created', 'period.opened', 'period.closed', 'weight.approved', 'import.users', 'import.grades', 'export.report'];
        $userIds = DB::table('users')->pluck('id')->toArray();
        $auditInsert = [];
        for ($i = 0; $i < 200; $i++) {
            $auditInsert[] = [
                'user_id' => $userIds[array_rand($userIds)],
                'action' => $actions[array_rand($actions)],
                'entity_type' => null,
                'entity_id' => null,
                'description' => 'Тестовое действие',
                'old_value' => null,
                'new_value' => null,
                'ip_address' => '192.168.' . mt_rand(1, 255) . '.' . mt_rand(1, 255),
                'created_at' => now()->subDays(mt_rand(0, 180))->subHours(mt_rand(0, 23)),
            ];
        }
        DB::table('audit_logs')->insert($auditInsert);
        $importInsert = [];
        for ($i = 0; $i < 30; $i++) {
            $type = mt_rand(0, 1) ? 'users' : 'grades';
            $saved = mt_rand(1, 50);
            $failed = mt_rand(0, 10);
            $importInsert[] = [
                'user_id' => $userIds[array_rand($userIds)],
                'import_type' => $type,
                'file_name' => "import_{$i}.csv",
                'file_path' => "/tmp/import_{$i}.csv",
                'file_size' => mt_rand(1000, 50000),
                'status' => $failed === 0 ? 'success' : ($saved === 0 ? 'failed' : 'partial'),
                'saved_count' => $saved,
                'failed_count' => $failed,
                'error_details' => $failed > 0 ? json_encode([['row' => 5, 'field' => 'value', 'message' => 'Test']]) : null,
                'created_at' => now()->subDays(mt_rand(0, 90)),
                'updated_at' => now()->subDays(mt_rand(0, 90)),
            ];
        }
        DB::table('import_logs')->insert($importInsert);
        $elapsed = round(microtime(true) - $t0, 1);
        $this->command->info('');
        $this->command->info("=== LARGE DEMO DATA CREATED in {$elapsed}s ===");
        $this->command->info('  admin / Admin123!');
        $this->command->info('  dean_1..dean_5 / Dean1234!');
        $this->command->info('  teacher_01..teacher_20 / Teacher123!');
        $this->command->info('  student_0001..student_0300 / Student123!');
        $this->command->info('');
        $this->command->info('  Students: ' . DB::table('students')->count());
        $this->command->info('  Grades: ' . DB::table('grades')->count());
        $this->command->info('  ModuleRatings: ' . DB::table('module_ratings')->count());
        $this->command->info('  FinalRatings: ' . DB::table('final_ratings')->count());
        $this->command->info('  CumulativeRatings: ' . DB::table('cumulative_ratings')->count());
        $this->command->info('  AuditLogs: ' . DB::table('audit_logs')->count());
        $this->command->info('  ImportLogs: ' . DB::table('import_logs')->count());
    }
}
