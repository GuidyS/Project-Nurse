import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Popover, PopoverContent, PopoverTrigger } from '@/components/ui/popover';
import {
  Command,
  CommandEmpty,
  CommandGroup,
  CommandInput,
  CommandItem,
  CommandList,
} from '@/components/ui/command';
import { Users, Search, UserPlus, BookOpen, Edit, Loader2, Check, ChevronsUpDown } from 'lucide-react';
import { useState, useEffect } from 'react';
import api from '@/lib/axios';
import { useToast } from '@/hooks/use-toast';

interface InstructorOption {
  id: string;
  name: string;
  courses_count: number;
}

/**
 * ช่องเลือกอาจารย์แบบค้นหาได้
 * ใช้ Combobox (Popover + Command) แทน Select เพราะ Select ของ Radix
 * มี typeahead ในตัวที่แย่งโฟกัสจากช่องค้นหา และจัดตำแหน่ง popup ใหม่ทุกครั้ง
 * ทำให้ช่องค้นหาเด้งขึ้นลงและพิมพ์ต่อเนื่องไม่ได้
 */
function FacultyPicker({
  value,
  onChange,
  instructors,
  placeholder,
  clearLabel,
  disabledId,
}: {
  value: string;
  onChange: (id: string) => void;
  instructors: InstructorOption[];
  placeholder: string;
  /** แสดงตัวเลือก "ไม่มี" ไว้บนสุด สำหรับช่องที่ไม่บังคับ */
  clearLabel?: string;
  /** อาจารย์ที่เลือกไม่ได้ในช่องนี้ (เลือกไว้แล้วในอีกช่อง) */
  disabledId?: string;
}) {
  const [open, setOpen] = useState(false);
  const [search, setSearch] = useState('');

  const keyword = search.trim().toLowerCase();
  const filtered = keyword
    ? instructors.filter(
        (i) => String(i.name || '').toLowerCase().includes(keyword) || String(i.id || '').toLowerCase().includes(keyword)
      )
    : instructors;
  const selected = instructors.find((i) => i.id === value);
  const label = selected ? `${selected.name} (${selected.courses_count} วิชา)` : '';

  const pick = (id: string) => {
    onChange(id);
    setOpen(false);
    setSearch('');
  };

  return (
    <Popover
      open={open}
      onOpenChange={setOpen}
      // modal จำเป็นเมื่อ Popover อยู่ใน Dialog — ไม่งั้น scroll lock ของ Dialog
      // จะบล็อกล้อเมาส์/ทัชแพดในรายการ (เพราะ popover ถูก portal ออกไปนอก dialog)
      modal
    >
      <PopoverTrigger asChild>
        <Button variant="outline" role="combobox" aria-expanded={open} className="w-full min-w-0 justify-between font-normal">
          <span className={`truncate ${label ? '' : 'text-muted-foreground'}`}>{label || placeholder}</span>
          <ChevronsUpDown className="ml-2 h-4 w-4 shrink-0 opacity-50" />
        </Button>
      </PopoverTrigger>
      <PopoverContent
        className="w-[--radix-popover-trigger-width] min-w-[18rem] p-0"
        align="start"
        sideOffset={4}
        // ความสูงกล่องคงที่เสมอ (ดูที่ CommandList) กล่องจึงไม่ถูกคำนวณตำแหน่งใหม่ตอนพิมพ์ค้นหา
        collisionPadding={12}
      >
        <Command
          // ค้นเองด้วย filtered จึงปิดตัวกรองในตัวของ cmdk
          shouldFilter={false}
          loop
        >
          <CommandInput placeholder="ค้นหาชื่อหรือรหัสอาจารย์..." value={search} onValueChange={setSearch} />
          {/* ตรึงความสูงไว้ (ไม่ใช่ max-h) กล่องจะได้ไม่หดขยายตอนกรอง
              overscroll-contain กัน scroll ทะลุไปเลื่อนหน้าหลังเมื่อเลื่อนสุดรายการ */}
          <CommandList className="h-[220px] max-h-[220px] overflow-y-auto overscroll-contain">
            <CommandEmpty>ไม่พบอาจารย์ที่ตรงกับ "{search}"</CommandEmpty>
            <CommandGroup>
              {clearLabel && !keyword && (
                <CommandItem value="__none__" onSelect={() => pick('')}>
                  <Check className={`mr-2 h-4 w-4 ${value === '' ? 'opacity-100' : 'opacity-0'}`} />
                  <span className="text-muted-foreground">{clearLabel}</span>
                </CommandItem>
              )}
              {filtered.map((instructor) => (
                <CommandItem
                  key={instructor.id}
                  value={instructor.id}
                  disabled={instructor.id === disabledId}
                  onSelect={() => pick(instructor.id)}
                >
                  <Check className={`mr-2 h-4 w-4 ${value === instructor.id ? 'opacity-100' : 'opacity-0'}`} />
                  {instructor.name} ({instructor.courses_count} วิชา)
                </CommandItem>
              ))}
            </CommandGroup>
          </CommandList>
        </Command>
      </PopoverContent>
    </Popover>
  );
}

/** ช่องกรอกชั่วโมงสอน (ทีละครึ่งชั่วโมง) */
function HoursInput({ value, onChange, disabled }: { value: string; onChange: (v: string) => void; disabled?: boolean }) {
  return (
    <div className="flex shrink-0 items-center gap-1.5">
      <Input
        type="number"
        inputMode="decimal"
        min={0.5}
        max={999}
        step={0.5}
        placeholder="0"
        value={value}
        onChange={(e) => onChange(e.target.value)}
        disabled={disabled}
        className="w-20 text-right"
        aria-label="ชั่วโมงสอน"
      />
      <span className="text-sm text-muted-foreground">ชม.</span>
    </div>
  );
}

/** ตรวจชั่วโมงสอน: คืนข้อความผิดพลาด หรือ null ถ้าถูกต้อง */
const hoursError = (value: string, label: string): string | null => {
  if (value.trim() === '') return `กรุณาระบุชั่วโมงสอนของ${label}`;
  const hours = Number(value);
  if (!Number.isFinite(hours) || hours <= 0 || hours > 999 || (hours * 2) % 1 !== 0) {
    return `ชั่วโมงสอนของ${label}ต้องอยู่ระหว่าง 0.5–999 ชั่วโมง (ทีละครึ่งชั่วโมง)`;
  }
  return null;
};

const formatHours = (hours: number | null | undefined) =>
  hours === null || hours === undefined ? '' : `${Number(hours).toLocaleString('th-TH', { maximumFractionDigits: 1 })} ชม.`;

export default function AssignInstructors() {
  const { toast } = useToast();
  const [searchTerm, setSearchTerm] = useState('');
  const [isDialogOpen, setIsDialogOpen] = useState(false);
  const [selectedCourse, setSelectedCourse] = useState<string | null>(null);
  const [selectedInstructor, setSelectedInstructor] = useState('');
  const [instructorHours, setInstructorHours] = useState('');
  const [selectedAssistant, setSelectedAssistant] = useState('');
  const [assistantHours, setAssistantHours] = useState('');

  const [coursesList, setCoursesList] = useState<any[]>([]);
  const [instructorsList, setInstructorsList] = useState<any[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [isSaving, setIsSaving] = useState(false);

  const fetchData = async () => {
    try {
      setIsLoading(true);
      const response = await api.get('/index.php?page=get-assign-data');
      if (response.data.status === 'success') {
        setCoursesList(response.data.data.courses || []);
        setInstructorsList(response.data.data.instructors || []);
      } else {
        toast({
          title: "ดึงข้อมูลล้มเหลว",
          description: response.data.message || "ไม่สามารถดึงข้อมูลภาระงานอาจารย์ได้",
          variant: "destructive"
        });
      }
    } catch (error: any) {
      console.error("Error fetching assign data:", error);
      toast({
        title: "เกิดข้อผิดพลาด",
        description: error?.response?.data?.message || "ไม่สามารถเชื่อมต่อเซิร์ฟเวอร์ในการดึงข้อมูลได้",
        variant: "destructive"
      });
    } finally {
      setIsLoading(false);
    }
  };

  useEffect(() => {
    fetchData();
  }, []);

  const filteredCourses = coursesList.filter(
    (course) =>
      course.name.toLowerCase().includes(searchTerm.toLowerCase()) ||
      course.code.toLowerCase().includes(searchTerm.toLowerCase()) ||
      (course.instructor && course.instructor.toLowerCase().includes(searchTerm.toLowerCase()))
  );

  const stats = {
    totalCourses: coursesList.length,
    assigned: coursesList.filter(c => c.instructor_id).length,
    unassigned: coursesList.filter(c => !c.instructor_id).length,
    totalInstructors: instructorsList.length,
  };

  const handleAssign = async () => {
    const problem =
      !selectedCourse || !selectedInstructor
        ? "กรุณาเลือกอาจารย์ประจำวิชา"
        : hoursError(instructorHours, "อาจารย์ประจำวิชา") ??
          (selectedAssistant && selectedAssistant === selectedInstructor
            ? "อาจารย์ประจำวิชาและอาจารย์ผู้ช่วยสอนต้องเป็นคนละท่าน"
            : selectedAssistant
              ? hoursError(assistantHours, "อาจารย์ผู้ช่วยสอน")
              : null);
    if (problem) {
      toast({ title: "แจ้งเตือน", description: problem, variant: "destructive" });
      return;
    }

    try {
      setIsSaving(true);
      const response = await api.post('/index.php?page=save-assign-instructor', {
        subject_code: selectedCourse,
        faculty_id: selectedInstructor,
        instructor_hours: instructorHours,
        assistant_id: selectedAssistant,
        assistant_hours: selectedAssistant ? assistantHours : '',
      });

      if (response.data.status === 'success') {
        toast({
          title: "สำเร็จ",
          description: response.data.message || "มอบหมายอาจารย์ผู้รับผิดชอบรายวิชาเรียบร้อยแล้ว"
        });
        setIsDialogOpen(false);
        setSelectedCourse(null);
        setSelectedInstructor('');
        fetchData();
      } else {
        toast({
          title: "เกิดข้อผิดพลาด",
          description: response.data.message || "ไม่สามารถบันทึกข้อมูลได้",
          variant: "destructive"
        });
      }
    } catch (error: any) {
      console.error("Error assigning instructor:", error);
      toast({
        title: "เกิดข้อผิดพลาด",
        description: error?.response?.data?.message || "เกิดข้อผิดพลาดในการส่งคำสั่งมอบหมายไปยังเซิร์ฟเวอร์",
        variant: "destructive"
      });
    } finally {
      setIsSaving(false);
    }
  };

  const handleUnassign = async () => {
    if (!selectedCourse) return;

    try {
      setIsSaving(true);
      const response = await api.post('/index.php?page=save-assign-instructor', {
        subject_code: selectedCourse,
        faculty_id: "" // ส่งค่าว่างเพื่อยกเลิกการมอบหมาย
      });

      if (response.data.status === 'success') {
        toast({
          title: "สำเร็จ",
          description: "ยกเลิกการมอบหมายอาจารย์เรียบร้อยแล้ว"
        });
        setIsDialogOpen(false);
        setSelectedCourse(null);
        setSelectedInstructor('');
        fetchData();
      } else {
        toast({
          title: "เกิดข้อผิดพลาด",
          description: response.data.message || "ไม่สามารถยกเลิกการมอบหมายได้",
          variant: "destructive"
        });
      }
    } catch (error: any) {
      console.error("Error unassigning instructor:", error);
      toast({
        title: "เกิดข้อผิดพลาด",
        description: error?.response?.data?.message || "เกิดข้อผิดพลาดในการส่งคำสั่งไปยังเซิร์ฟเวอร์",
        variant: "destructive"
      });
    } finally {
      setIsSaving(false);
    }
  };

  const openAssignDialog = (courseId: string) => {
    setSelectedCourse(courseId);
    // ดึงค่าอาจารย์คนเดิมที่สอนอยู่ออกมารอใน dropdown ถ้ามี
    const currentCourse = coursesList.find(c => c.id === courseId);
    setSelectedInstructor(currentCourse?.instructor_id || '');
    setInstructorHours(currentCourse?.instructor_hours != null ? String(currentCourse.instructor_hours) : '');
    setSelectedAssistant(currentCourse?.assistant_id || '');
    setAssistantHours(currentCourse?.assistant_hours != null ? String(currentCourse.assistant_hours) : '');
    setIsDialogOpen(true);
  };

  return (
    <>
      <div className="app-page">
        <div className="app-page-header">
          <div>
            <h1 className="app-page-title">จัดอาจารย์ผู้สอน</h1>
            <p className="app-page-description">มอบหมายอาจารย์ประจำวิชาให้กับรายวิชาในหลักสูตร</p>
          </div>
        </div>

        {/* Stats */}
        <div className="grid gap-4 md:grid-cols-4">
          <Card className="app-stat-card">
            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
              <CardTitle className="text-sm font-medium">รายวิชาทั้งหมด</CardTitle>
              <BookOpen className="h-4 w-4 text-muted-foreground" />
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold">{isLoading ? "-" : stats.totalCourses}</div>
            </CardContent>
          </Card>
          <Card className="app-stat-card">
            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
              <CardTitle className="text-sm font-medium">มอบหมายแล้ว</CardTitle>
              <Users className="h-4 w-4 text-green-500" />
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold text-green-600">{isLoading ? "-" : stats.assigned}</div>
            </CardContent>
          </Card>
          <Card className="app-stat-card">
            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
              <CardTitle className="text-sm font-medium">ยังไม่มอบหมาย</CardTitle>
              <Users className="h-4 w-4 text-destructive" />
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold text-destructive">{isLoading ? "-" : stats.unassigned}</div>
            </CardContent>
          </Card>
          <Card className="app-stat-card">
            <CardHeader className="flex flex-row items-center justify-between space-y-0 pb-2">
              <CardTitle className="text-sm font-medium">อาจารย์ทั้งหมด</CardTitle>
              <Users className="h-4 w-4 text-muted-foreground" />
            </CardHeader>
            <CardContent>
              <div className="text-2xl font-bold">{isLoading ? "-" : stats.totalInstructors}</div>
            </CardContent>
          </Card>
        </div>

        {/* Courses Table */}
        <Card className="app-section-card">
          <CardHeader>
            <CardTitle>รายวิชาในหลักสูตร</CardTitle>
            <CardDescription>รายวิชาทั้งหมดและอาจารย์ผู้รับผิดชอบ</CardDescription>
            <div className="flex flex-col gap-3 pt-4 lg:flex-row lg:items-center lg:justify-between">
              <div className="flex items-center gap-2 flex-1">
                <Search className="h-4 w-4 text-muted-foreground shrink-0" />
                <Input
                  placeholder="ค้นหารหัสวิชา, ชื่อวิชา หรืออาจารย์..."
                  value={searchTerm}
                  onChange={(e) => setSearchTerm(e.target.value)}
                  className="max-w-sm"
                />
              </div>
            </div>
          </CardHeader>
          <CardContent>
            {isLoading ? (
              <div className="flex h-64 items-center justify-center">
                <Loader2 className="h-8 w-8 animate-spin text-primary" />
              </div>
            ) : filteredCourses.length === 0 ? (
              <div className="text-center py-12 text-muted-foreground border-2 border-dashed rounded-lg">
                ไม่พบวิชาตามเงื่อนไขที่สืบค้น
              </div>
            ) : (
              // แสดงประมาณ 10 แถวแล้วเลื่อนดูส่วนที่เหลือ (หัวตารางตรึงไว้ด้านบน)
              // [&>div]:overflow-visible จำเป็น เพราะ <Table> มี wrapper overflow ของตัวเอง
              // ถ้าไม่ปิด หัวตาราง sticky จะไปยึดกับ wrapper นั้นแทนกล่องนี้ แล้วเลื่อนตามเนื้อหา
              <div className="max-h-[47rem] overflow-auto overscroll-contain rounded-lg border [&>div]:overflow-visible">
              <Table>
                <TableHeader className="sticky top-0 z-10 bg-card">
                  <TableRow>
                    <TableHead className="whitespace-nowrap">รหัสวิชา</TableHead>
                    <TableHead>ชื่อวิชา</TableHead>
                    <TableHead className="text-center">หน่วยกิต</TableHead>
                    <TableHead className="text-center">อาจารย์ประจำวิชา</TableHead>
                    <TableHead className="text-center">การดำเนินการ</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {filteredCourses.map((course) => (
                    <TableRow key={course.id}>
                      <TableCell className="font-medium whitespace-nowrap">{course.code}</TableCell>
                      <TableCell>{course.name}</TableCell>
                      <TableCell className="text-center">{course.credits}</TableCell>
                      <TableCell className="text-center">
                        {course.instructor ? (
                          <div className="flex flex-col items-center gap-1">
                            <Badge className="bg-green-500 px-2.5 py-0.5">
                              {course.instructor}
                              <span className="ml-1 font-normal opacity-90">· {course.instructor_hours != null ? formatHours(course.instructor_hours) : 'ยังไม่ระบุ'}</span>
                            </Badge>
                            {course.assistant && (
                              <span className="text-xs text-muted-foreground">
                                ผู้ช่วยสอน: {course.assistant}
                                {` · ${course.assistant_hours != null ? formatHours(course.assistant_hours) : 'ยังไม่ระบุ'}`}
                              </span>
                            )}
                          </div>
                        ) : (
                          <Badge variant="destructive" className="px-2.5 py-0.5">ยังไม่มอบหมาย</Badge>
                        )}
                      </TableCell>
                      <TableCell className="text-center">
                        <Button
                          variant={course.instructor ? 'outline' : 'default'}
                          size="sm"
                          onClick={() => openAssignDialog(course.id)}
                          className="h-8"
                        >
                          {course.instructor ? (
                            <>
                              <Edit className="mr-1.5 h-3.5 w-3.5" />
                              เปลี่ยน
                            </>
                          ) : (
                            <>
                              <UserPlus className="mr-1.5 h-3.5 w-3.5" />
                              มอบหมาย
                            </>
                          )}
                        </Button>
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
              </div>
            )}
          </CardContent>
        </Card>

        {/* Instructors Overview */}
        <Card className="app-section-card">
          <CardHeader>
            <CardTitle>ภาระงานอาจารย์</CardTitle>
            <CardDescription>จำนวนรายวิชาที่อาจารย์แต่ละท่านรับผิดชอบ</CardDescription>
          </CardHeader>
          <CardContent>
            {isLoading ? (
              <div className="flex h-32 items-center justify-center">
                <Loader2 className="h-8 w-8 animate-spin text-primary" />
              </div>
            ) : instructorsList.length === 0 ? (
              <div className="text-center py-6 text-muted-foreground">ไม่พบข้อมูลอาจารย์</div>
            ) : (
              // แสดงประมาณ 10 คนแล้วเลื่อนดูส่วนที่เหลือ
              <div className="max-h-[23rem] overflow-y-auto overscroll-contain rounded-lg border p-3 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                {instructorsList.map((instructor) => (
                  <div
                    key={instructor.id}
                    className="app-interactive-card flex items-center justify-between p-4"
                  >
                    <div>
                      <p className="font-semibold text-foreground">{instructor.name}</p>
                      <p className="text-xs text-muted-foreground mt-0.5">รหัส: {instructor.id}</p>
                    </div>
                    <Badge variant={instructor.courses_count > 0 ? 'default' : 'secondary'} className="text-xs">
                      {instructor.courses_count} วิชา
                    </Badge>
                  </div>
                ))}
              </div>
            )}
          </CardContent>
        </Card>

        {/* Assign Dialog */}
        <Dialog open={isDialogOpen} onOpenChange={setIsDialogOpen}>
          <DialogContent className="app-dialog-xl">
            <DialogHeader>
              <DialogTitle>มอบหมายอาจารย์ผู้รับผิดชอบรายวิชา</DialogTitle>
              <DialogDescription>
                เลือกอาจารย์ประจำวิชา อาจารย์ผู้ช่วยสอน (ถ้ามี) และระบุจำนวนชั่วโมงที่สอนในรายวิชานี้
              </DialogDescription>
            </DialogHeader>
            <div className="grid gap-4 py-4">
              <div className="grid gap-2 border-b pb-3">
                <Label className="font-semibold">รายวิชา</Label>
                <p className="text-sm font-medium text-foreground bg-muted p-2 rounded">
                  {coursesList.find(c => c.id === selectedCourse)?.code} - {coursesList.find(c => c.id === selectedCourse)?.name}
                </p>
              </div>
              <div className="grid gap-2">
                <Label className="font-semibold">อาจารย์ประจำวิชา</Label>
                <div className="flex items-center gap-2">
                  <div className="min-w-0 flex-1">
                    <FacultyPicker
                      value={selectedInstructor}
                      onChange={setSelectedInstructor}
                      instructors={instructorsList}
                      placeholder="กรุณาเลือกอาจารย์..."
                      disabledId={selectedAssistant}
                    />
                  </div>
                  <HoursInput value={instructorHours} onChange={setInstructorHours} disabled={isSaving} />
                </div>
              </div>
              <div className="grid gap-2">
                <Label className="font-semibold">
                  อาจารย์ผู้ช่วยสอน <span className="font-normal text-muted-foreground">(ถ้ามี)</span>
                </Label>
                <div className="flex items-center gap-2">
                  <div className="min-w-0 flex-1">
                    <FacultyPicker
                      value={selectedAssistant}
                      onChange={(id) => {
                        setSelectedAssistant(id);
                        if (!id) setAssistantHours('');
                      }}
                      instructors={instructorsList}
                      placeholder="ไม่มีผู้ช่วยสอน"
                      clearLabel="ไม่มีผู้ช่วยสอน"
                      disabledId={selectedInstructor}
                    />
                  </div>
                  <HoursInput value={assistantHours} onChange={setAssistantHours} disabled={isSaving || !selectedAssistant} />
                </div>
              </div>
            </div>
            <DialogFooter className="flex flex-col-reverse sm:flex-row sm:justify-between sm:items-center gap-2">
              {coursesList.find(c => c.id === selectedCourse)?.instructor_id ? (
                <Button
                  variant="destructive"
                  onClick={handleUnassign}
                  disabled={isSaving}
                  className="sm:mr-auto w-full sm:w-auto"
                >
                  {isSaving && <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />}
                  ยกเลิกการมอบหมาย
                </Button>
              ) : (
                <div className="hidden sm:block" />
              )}
              <div className="flex flex-col sm:flex-row gap-2 w-full sm:w-auto justify-end sm:ml-auto">
                <Button variant="outline" onClick={() => setIsDialogOpen(false)} disabled={isSaving} className="w-full sm:w-auto">
                  ยกเลิก
                </Button>
                <Button onClick={handleAssign} disabled={isSaving} className="w-full sm:w-auto">
                  {isSaving && <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />}
                  มอบหมาย
                </Button>
              </div>
            </DialogFooter>
          </DialogContent>
        </Dialog>
      </div>
    </>
  );
}
