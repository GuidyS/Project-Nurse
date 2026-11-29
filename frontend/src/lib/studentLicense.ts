import api from "@/lib/axios";

/**
 * ผลสอบใบประกอบวิชาชีพของนักศึกษา — ผู้ดูแลระบบเป็นผู้บันทึก (นักศึกษาดูได้อย่างเดียว)
 * กติกาเดิมของระบบ: ติ๊กว่าผ่านแล้วต้องมีไฟล์หลักฐาน (PDF/JPG/PNG ไม่เกิน 5 MB)
 */

export const STUDENT_LICENSE_ITEMS = [
  {
    key: "first_attempt",
    label: "ผ่านใบประกอบวิชาชีพครั้งแรก",
    passedField: "license_first_attempt_passed",
    pathField: "license_first_attempt_evidence_path",
    nameField: "license_first_attempt_evidence_name",
    fileField: "license_first_attempt_evidence",
  },
  {
    key: "within_one_year",
    label: "ผ่านใบประกอบวิชาชีพภายใน 1 ปี",
    passedField: "license_within_one_year_passed",
    pathField: "license_within_one_year_evidence_path",
    nameField: "license_within_one_year_evidence_name",
    fileField: "license_within_one_year_evidence",
  },
] as const;

export type StudentLicenseItem = (typeof STUDENT_LICENSE_ITEMS)[number];

/** ค่าที่บันทึกอยู่ในฐานข้อมูล (จาก GET admin-student-license) */
export type StudentLicenseCurrent = Record<string, string | number | null>;

export interface StudentLicenseDraft {
  passed: Record<string, boolean>;
  files: Record<string, File | null>;
  errors: Record<string, string>;
}

export const STUDENT_LICENSE_EVIDENCE_TYPES = ["application/pdf", "image/jpeg", "image/png"];
export const STUDENT_LICENSE_EVIDENCE_MAX_BYTES = 5 * 1024 * 1024;

const apiBaseUrl = (import.meta.env.VITE_API_BASE_URL || "http://localhost:8080").replace(/\/$/, "");
export const studentLicenseEvidenceUrl = (path: unknown) => {
  const raw = String(path ?? "").trim();
  if (!raw) return "";
  if (/^https?:\/\//i.test(raw)) return raw;
  return `${apiBaseUrl}/${raw.replace(/^\//, "")}`;
};

export const isStudentLicensePassed = (value: unknown) => value === true || value === 1 || value === "1" || value === "true";

export const draftFromCurrent = (current: StudentLicenseCurrent | null): StudentLicenseDraft => ({
  passed: Object.fromEntries(STUDENT_LICENSE_ITEMS.map((item) => [item.passedField, isStudentLicensePassed(current?.[item.passedField])])),
  files: {},
  errors: {},
});

export const loadStudentLicense = async (studentId: string): Promise<StudentLicenseCurrent> => {
  const res = await api.get("/index.php?page=admin-student-license", { params: { student_id: studentId } });
  return (res.data?.data ?? {}) as StudentLicenseCurrent;
};

/** คืนข้อความผิดพลาดแรกที่เจอ (null = พร้อมบันทึก) — ตรวจก่อนบันทึกอะไรทั้งนั้น */
export const validateStudentLicenseDraft = (
  draft: StudentLicenseDraft,
  current: StudentLicenseCurrent | null,
): string | null => {
  for (const item of STUDENT_LICENSE_ITEMS) {
    if (draft.errors[item.fileField]) return draft.errors[item.fileField];
    if (draft.passed[item.passedField] && !draft.files[item.fileField] && !current?.[item.pathField]) {
      return `ต้องแนบหลักฐานสำหรับ${item.label}`;
    }
  }
  return null;
};

export const saveStudentLicense = async (studentId: string, draft: StudentLicenseDraft) => {
  const payload = new FormData();
  payload.append("student_id", studentId);
  for (const item of STUDENT_LICENSE_ITEMS) {
    payload.append(item.passedField, draft.passed[item.passedField] ? "1" : "0");
    const file = draft.files[item.fileField];
    if (file) payload.append(item.fileField, file);
  }
  return api.post("/index.php?page=admin-student-license", payload, {
    headers: { "Content-Type": "multipart/form-data" },
  });
};
