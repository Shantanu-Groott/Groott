<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use App\Repositories\Content\CurriculumRepository;
use App\Repositories\Student\AcademicStructureRepository;
use DomainException;

final class SubjectProvisioner
{
    private CurriculumRepository $curricula;
    private AcademicStructureRepository $academics;

    public function __construct(?CurriculumRepository $curricula = null, ?AcademicStructureRepository $academics = null)
    {
        $this->curricula = $curricula ?? new CurriculumRepository();
        $this->academics = $academics ?? new AcademicStructureRepository();
    }

    /**
     * Explicitly and idempotently provisions a Student DB subject from a Content DB curriculum by immutable `code`.
     *
     * @return array{status:string, subject_id:int, code:string, message:string}
     */
    public function provisionFromCurriculum(string $curriculumId, int $departmentId = 1, int $credits = 4): array
    {
        $cur = $this->curricula->findById($curriculumId);
        if (!$cur) {
            throw new DomainException('Curriculum not found.');
        }

        $code = strtoupper(trim((string)$cur['code']));
        if ($code === '') {
            throw new DomainException('Curriculum has no immutable code.');
        }

        $existing = $this->academics->findSubjectByCode($code);
        if ($existing) {
            $nameDiffers = trim((string)$existing['name']) !== trim((string)$cur['title']);
            $msg = $nameDiffers
                ? "Subject [{$code}] already exists as \"{$existing['name']}\" (curriculum title: \"{$cur['title']}\"). Left existing subject unchanged."
                : "Subject [{$code}] already provisioned (ID #{$existing['id']}).";

            return [
                'status'     => $nameDiffers ? 'mismatch' : 'matched',
                'subject_id' => (int)$existing['id'],
                'code'       => $code,
                'message'    => $msg,
            ];
        }

        $subjectId = $this->academics->createSubject(
            $departmentId,
            $code,
            (string)$cur['title'],
            $credits,
            (string)($cur['instructor_name'] ?? 'Faculty Lead'),
            (string)($cur['instructor_title'] ?? 'Instructor')
        );

        AuditService::log(
            'subject.provision',
            'student',
            'subject',
            $subjectId,
            null,
            ['code' => $code, 'name' => $cur['title'], 'curriculum_id' => $curriculumId]
        );

        return [
            'status'     => 'created',
            'subject_id' => $subjectId,
            'code'       => $code,
            'message'    => "Provisioned subject [{$code}] (#{$subjectId}) in Student DB.",
        ];
    }

    /** Provisions all published curricula and reports per-code status. */
    public function provisionAllPublished(int $departmentId = 1): array
    {
        $rows = Db::content()->query("SELECT id FROM curricula WHERE status = 'published'")->fetchAll(\PDO::FETCH_COLUMN);
        $results = [];
        foreach ($rows as $cid) {
            $results[] = $this->provisionFromCurriculum((string)$cid, $departmentId);
        }
        return $results;
    }
}
