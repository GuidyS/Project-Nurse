import { useRef } from "react";
import { FileText, Upload } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Checkbox } from "@/components/ui/checkbox";
import { Label } from "@/components/ui/label";
import {
  STUDENT_LICENSE_EVIDENCE_MAX_BYTES,
  STUDENT_LICENSE_EVIDENCE_TYPES,
  STUDENT_LICENSE_ITEMS,
  studentLicenseEvidenceUrl,
  type StudentLicenseCurrent,
  type StudentLicenseDraft,
  type StudentLicenseItem,
} from "@/lib/studentLicense";

/** ช่องบันทึกผลสอบใบประกอบวิชาชีพในกล่อง "แก้ไขข้อมูลผู้ใช้" ของผู้ดูแลระบบ */
export function StudentLicenseFields({
  current,
  draft,
  onChange,
  disabled,
}: {
  current: StudentLicenseCurrent | null;
  draft: StudentLicenseDraft;
  onChange: (next: StudentLicenseDraft) => void;
  disabled?: boolean;
}) {
  const fileInputs = useRef<Record<string, HTMLInputElement | null>>({});

  const setPassed = (item: StudentLicenseItem, checked: boolean) =>
    onChange({
      passed: { ...draft.passed, [item.passedField]: checked },
      // ยกเลิกติ๊กแล้วไฟล์ที่เพิ่งเลือกไว้ก็ไม่ต้องส่ง
      files: checked ? draft.files : { ...draft.files, [item.fileField]: null },
      errors: { ...draft.errors, [item.fileField]: "" },
    });

  const pickFile = (item: StudentLicenseItem, file: File | null) => {
    if (!file) return;
    let error = "";
    if (!STUDENT_LICENSE_EVIDENCE_TYPES.includes(file.type)) error = "รองรับเฉพาะไฟล์ PDF, JPG หรือ PNG";
    else if (file.size > STUDENT_LICENSE_EVIDENCE_MAX_BYTES) error = "ไฟล์หลักฐานต้องมีขนาดไม่เกิน 5 MB";
    onChange({
      ...draft,
      files: { ...draft.files, [item.fileField]: error ? null : file },
      errors: { ...draft.errors, [item.fileField]: error },
    });
  };

  return (
    <div className="col-span-2 space-y-3">
      <Label>ผลสอบใบประกอบวิชาชีพ</Label>
      {current === null ? (
        <p className="text-xs text-muted-foreground">กำลังโหลด...</p>
      ) : (
        <div className="grid gap-3 sm:grid-cols-2">
          {STUDENT_LICENSE_ITEMS.map((item) => {
            const checked = Boolean(draft.passed[item.passedField]);
            const selectedFile = draft.files[item.fileField];
            const existingUrl = studentLicenseEvidenceUrl(current[item.pathField]);
            const error = draft.errors[item.fileField];
            return (
              <div key={item.key} className="space-y-3 rounded-lg border border-border p-3">
                <div className="flex items-start gap-3">
                  <Checkbox
                    id={`admin-${item.passedField}`}
                    checked={checked}
                    onCheckedChange={(value) => setPassed(item, value === true)}
                    disabled={disabled}
                  />
                  <div className="space-y-1">
                    <Label htmlFor={`admin-${item.passedField}`} className="font-medium">{item.label}</Label>
                    <p className="text-xs text-muted-foreground">ติ๊กแล้วต้องแนบหลักฐาน</p>
                  </div>
                </div>

                {checked && (
                  <div className="ml-7 space-y-1">
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => fileInputs.current[item.fileField]?.click()}
                      disabled={disabled}
                    >
                      <Upload className="mr-2 h-4 w-4" />
                      {selectedFile || existingUrl ? "เปลี่ยนหลักฐาน" : "แนบหลักฐาน"}
                    </Button>
                    <input
                      ref={(node) => {
                        fileInputs.current[item.fileField] = node;
                      }}
                      type="file"
                      accept="application/pdf,image/jpeg,image/png"
                      className="hidden"
                      onChange={(e) => {
                        pickFile(item, e.target.files?.[0] ?? null);
                        e.target.value = "";
                      }}
                    />
                    <div className="min-w-0 text-xs text-muted-foreground">
                      {selectedFile ? (
                        <p className="truncate">ไฟล์ใหม่: {selectedFile.name}</p>
                      ) : existingUrl ? (
                        <a
                          href={existingUrl}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="inline-flex items-center gap-1 text-primary hover:underline"
                        >
                          <FileText className="h-3.5 w-3.5" />
                          {String(current[item.nameField] || "ดูหลักฐานเดิม")}
                        </a>
                      ) : (
                        <p>PDF, JPG หรือ PNG ขนาดไม่เกิน 5 MB</p>
                      )}
                      {error && <p className="text-destructive">{error}</p>}
                    </div>
                  </div>
                )}
              </div>
            );
          })}
        </div>
      )}
    </div>
  );
}
