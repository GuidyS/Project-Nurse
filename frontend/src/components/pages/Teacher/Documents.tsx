import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogDescription, DialogTrigger, DialogFooter } from '@/components/ui/dialog';
import { Upload, Download, Search, Eye, Trash2, Loader2 } from 'lucide-react';
import { useState, useEffect } from 'react';
import { useToast } from "@/hooks/use-toast";
import api from "@/lib/axios";
import { useAcademicYear } from "@/hooks/use-academic-year";

type DocumentItem = {
  id: string;
  name: string;
  type: string;
  course: string;
  academic_year: string;
  uploadedAt: string;
  fileUrl?: string;
  downloadUrl?: string;
};

export default function Documents() {
  const currentAcademicYear = useAcademicYear();
  const { toast } = useToast();
  const [searchTerm, setSearchTerm] = useState('');
  const [typeFilter, setTypeFilter] = useState('all');
  const [yearFilter, setYearFilter] = useState('all');
  const [documents, setDocuments] = useState<DocumentItem[]>([]);
  const [courses, setCourses] = useState<{ subject_code: string, subject_name_th: string }[]>([]);
  const [isLoading, setIsLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const isAdmin = (() => {
    try {
      return Number(JSON.parse(localStorage.getItem('user') || '{}').role_id) === 1;
    } catch {
      return false;
    }
  })();

  const [isDialogOpen, setIsDialogOpen] = useState(false);
  const [isDeleteOpen, setIsDeleteOpen] = useState(false);
  const [deleteId, setDeleteId] = useState<string | null>(null);

  const [newDocument, setNewDocument] = useState<{
    name: string;
    type: string;
    course: string;
    academic_year: string;
    semester: string;
    google_drive_link: string;
  }>({
    name: '', type: '', course: '', academic_year: '', semester: '1', google_drive_link: ''
  });

  // 🌟 ดึงข้อมูลจาก API เมื่อเปิดหน้าเว็บ
  const fetchDocuments = async () => {
    try {
      setIsLoading(true);
      setLoadError('');
      const response = await api.get('/index.php?page=get-documents');
      if (response.data.status === 'success') {
        const payload = response.data.data;
        if (Array.isArray(payload)) {
          setDocuments(payload);
          setCourses([]);
        } else if (payload && typeof payload === 'object') {
          setDocuments(Array.isArray(payload.documents) ? payload.documents : []);
          setCourses(Array.isArray(payload.courses) ? payload.courses : []);
        } else {
          setDocuments([]);
          setCourses([]);
        }
      } else {
        throw new Error(response.data?.message || 'ไม่สามารถดึงข้อมูลเอกสารได้');
      }
    } catch (error) {
      setDocuments([]);
      setCourses([]);
      setLoadError('ไม่สามารถดึงข้อมูลเอกสารได้');
      toast({ title: "ข้อผิดพลาด", description: "ไม่สามารถดึงข้อมูลเอกสารได้", variant: "destructive" });
    } finally {
      setIsLoading(false);
    }
  };

  useEffect(() => { fetchDocuments(); }, []);

  const safeDocuments = Array.isArray(documents) ? documents : [];
  const documentTypes = [...new Set(safeDocuments.map((doc) => doc.type).filter(Boolean))].sort((a, b) => a.localeCompare(b, 'th'));
  const academicYears = [...new Set(safeDocuments.map((doc) => String(doc.academic_year)).filter(Boolean))].sort((a, b) => Number(b) - Number(a));

  const filteredDocuments = safeDocuments.filter((doc) => {
    const searchLower = searchTerm.toLowerCase();
    return (
      (typeFilter === 'all' || doc.type === typeFilter) &&
      (yearFilter === 'all' || String(doc.academic_year) === yearFilter) &&
      ((doc.name || '').toLowerCase().includes(searchLower) ||
        (doc.type || '').toLowerCase().includes(searchLower) ||
        (doc.course || '').toLowerCase().includes(searchLower))
    );
  });

  // 🌟 ฟังก์ชันส่งข้อมูลอัปโหลดไปบันทึก
  const handleUpload = async () => {
    const year = Number(newDocument.academic_year);
    if (!/^\d{4}$/.test(newDocument.academic_year) || year < 2500 || year > 2700) {
      toast({ title: "กรุณาระบุปีการศึกษา พ.ศ. 2500–2700", variant: "destructive" });
      return;
    }
    if (!newDocument.name || !newDocument.type || !newDocument.course || !newDocument.google_drive_link) {
      toast({ title: "แจ้งเตือน", description: "กรุณากรอกข้อมูลและแนบลิงก์ให้ครบถ้วน", variant: "destructive" });
      return;
    }

    try {
      // Send as JSON since we don't have files anymore
      const payload = {
        name: newDocument.name,
        type: newDocument.type,
        course: newDocument.course,
        academic_year: newDocument.academic_year,
        semester: newDocument.semester,
        google_drive_link: newDocument.google_drive_link
      };

      const response = await api.post('/index.php?page=upload-document', payload);
      
      if (response.data.status === 'success') {
        toast({ title: "สำเร็จ", description: "บันทึกข้อมูลเอกสารเรียบร้อยแล้ว" });
        setIsDialogOpen(false);
        setNewDocument({ name: '', type: '', course: '', academic_year: '', semester: '1', google_drive_link: '' });
        fetchDocuments(); // รีเฟรชข้อมูล
      } else {
        toast({ title: "ข้อผิดพลาด", description: response.data.message || "ไม่สามารถอัปโหลดได้", variant: "destructive" });
      }
    } catch (error: any) {
      toast({ title: "ข้อผิดพลาด", description: error.response?.data?.message || "ไม่สามารถอัปโหลดได้", variant: "destructive" });
    }
  };

  // 🌟 ฟังก์ชันลบเอกสาร
  const handleDelete = async () => {
    if (!deleteId) return;
    try {
      const response = await api.post('/index.php?page=delete-document', { document_id: deleteId });
      if (response.data.status === 'success') {
        toast({ title: "สำเร็จ", description: "ลบเอกสารออกจากระบบแล้ว" });
        fetchDocuments(); // รีเฟรชข้อมูล
      }
    } catch (error) {
      toast({ title: "ข้อผิดพลาด", description: "ไม่สามารถลบเอกสารได้", variant: "destructive" });
    } finally {
      setIsDeleteOpen(false);
      setDeleteId(null);
    }
  };

  if (isLoading) {
    return <div className="flex h-96 items-center justify-center"><Loader2 className="h-8 w-8 animate-spin text-primary" /></div>;
  }

  if (loadError) {
    return (
      <div className="space-y-6">
        <div className="app-page-header">
          <div>
            <h1 className="app-page-title">คลังเอกสาร มคอ.</h1>
            <p className="app-page-description">จัดการเอกสารรายวิชาต่างๆ</p>
          </div>
        </div>
        <div className="rounded-md border border-destructive/30 bg-destructive/10 px-4 py-3 text-sm text-destructive" role="alert">
          {loadError}
        </div>
      </div>
    );
  }

  return (
    <>
      <div className="space-y-6">
        <div className="app-page-header">
          <div>
            <h1 className="app-page-title">คลังเอกสาร มคอ.</h1>
            <p className="app-page-description">จัดการเอกสารรายวิชาต่างๆ</p>
          </div>
          {isAdmin && <Dialog open={isDialogOpen} onOpenChange={(open) => {
            if (open) setNewDocument((draft) => ({ ...draft, academic_year: draft.academic_year || String(currentAcademicYear) }));
            setIsDialogOpen(open);
          }}>
            <DialogTrigger asChild>
              <Button>
                <Upload className="mr-2 h-4 w-4" />
                อัปโหลดเอกสาร
              </Button>
            </DialogTrigger>
            <DialogContent>
              <DialogHeader>
                <DialogTitle>อัปโหลดเอกสาร</DialogTitle>
                <DialogDescription>
                  กรุณากรอกข้อมูลเอกสารที่ต้องการอัปโหลด
                </DialogDescription>
              </DialogHeader>
              <div className="grid gap-4 py-4">
                <div className="grid grid-cols-2 gap-4">
                  <div className="grid gap-2">
                    <Label>ปีการศึกษา</Label>
                    <Input
                      type="number"
                      value={newDocument.academic_year}
                      onChange={(e) => setNewDocument({ ...newDocument, academic_year: e.target.value })}
                    />
                  </div>
                  <div className="grid gap-2">
                    <Label>ภาคการศึกษา</Label>
                    <Select value={newDocument.semester} onValueChange={(v) => setNewDocument({ ...newDocument, semester: v })}>
                      <SelectTrigger><SelectValue placeholder="เลือกเทอม" /></SelectTrigger>
                      <SelectContent>
                        <SelectItem value="1">เทอม 1</SelectItem>
                        <SelectItem value="2">เทอม 2</SelectItem>
                        <SelectItem value="3">เทอม 3</SelectItem>
                      </SelectContent>
                    </Select>
                  </div>
                </div>

                <div className="grid gap-2">
                  <Label>รายวิชา</Label>
                  <Select value={newDocument.course} onValueChange={(v) => setNewDocument({ ...newDocument, course: v })}>
                    <SelectTrigger><SelectValue placeholder="เลือกรายวิชา" /></SelectTrigger>
                    <SelectContent>
                      {courses.map(c => (
                        <SelectItem key={c.subject_code} value={c.subject_code}>
                          {c.subject_code} - {c.subject_name_th}
                        </SelectItem>
                      ))}
                    </SelectContent>
                  </Select>
                </div>

                <div className="grid gap-2">
                  <Label>ประเภท</Label>
                  <Select value={newDocument.type} onValueChange={(v) => setNewDocument({ ...newDocument, type: v })}>
                    <SelectTrigger><SelectValue placeholder="เลือกประเภท" /></SelectTrigger>
                    <SelectContent>
                      <SelectItem value="มคอ.3">มคอ.3 (รายละเอียดของรายวิชา)</SelectItem>
                      <SelectItem value="มคอ.4">มคอ.4 (รายละเอียดประสบการณ์ภาคสนาม)</SelectItem>
                      <SelectItem value="มคอ.5">มคอ.5 (รายงานผลการดำเนินการรายวิชา)</SelectItem>
                      <SelectItem value="มคอ.6">มคอ.6 (รายงานผลการดำเนินการประสบการณ์ภาคสนาม)</SelectItem>
                      <SelectItem value="other">อื่นๆ</SelectItem>
                    </SelectContent>
                  </Select>
                </div>

                <div className="grid gap-2">
                  <Label>ชื่อเอกสาร (Optional)</Label>
                  <Input
                    value={newDocument.name || ''}
                    onChange={(e) => setNewDocument({ ...newDocument, name: e.target.value })}
                    placeholder="เช่น มคอ.3 - NUR101"
                  />
                </div>

                <div className="grid gap-2">
                  <Label>ลิงก์ Google Drive</Label>
                  <Input 
                    type="url" 
                    placeholder="https://drive.google.com/file/d/..."
                    value={newDocument.google_drive_link}
                    onChange={(e) => setNewDocument({ ...newDocument, google_drive_link: e.target.value })} 
                  />
                </div>
              </div>
              <DialogFooter>
                <Button variant="outline" onClick={() => setIsDialogOpen(false)}>
                  ยกเลิก
                </Button>
                <Button onClick={handleUpload}>อัปโหลด</Button>
              </DialogFooter>
            </DialogContent>
          </Dialog>}
        </div>

        {/* Table */}
        <Card>
          <CardHeader>
            <CardTitle className="flex items-center justify-between">รายการเอกสาร
              <Badge variant="outline">เอกสารทั้งหมด {documents.length}</Badge>
            </CardTitle>
            <div className="flex flex-wrap items-center gap-3 pt-4">
              <div className="relative w-full sm:max-w-sm">
                <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                <Input
                  placeholder="ค้นหาเอกสาร..."
                  aria-label="ค้นหาเอกสาร"
                  value={searchTerm}
                  onChange={(e) => setSearchTerm(e.target.value)}
                  className="pl-9"
                />
              </div>
              <Select value={typeFilter} onValueChange={setTypeFilter}>
                <SelectTrigger className="w-full sm:w-[190px]" aria-label="กรองประเภท มคอ.">
                  <SelectValue placeholder="ประเภท มคอ." />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all">ทุกประเภท มคอ.</SelectItem>
                  {documentTypes.map((type) => <SelectItem key={type} value={type}>{type}</SelectItem>)}
                </SelectContent>
              </Select>
              <Select value={yearFilter} onValueChange={setYearFilter}>
                <SelectTrigger className="w-full sm:w-[170px]" aria-label="กรองปีการศึกษา">
                  <SelectValue placeholder="ปีการศึกษา" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all">ทุกปีการศึกษา</SelectItem>
                  {academicYears.map((year) => <SelectItem key={year} value={year}>ปีการศึกษา {year}</SelectItem>)}
                </SelectContent>
              </Select>
            </div>
          </CardHeader>

          <CardContent>
            <Table>
              <TableHeader>
                <TableRow>
                  <TableHead>ชื่อเอกสาร</TableHead>
                  <TableHead>ประเภท</TableHead>
                  <TableHead>รายวิชา</TableHead>
                  <TableHead>ปีการศึกษา</TableHead>
                  <TableHead>วันที่อัปโหลด</TableHead>
                  <TableHead>การดำเนินการ</TableHead>
                </TableRow>
              </TableHeader>

              <TableBody>
                {filteredDocuments.length > 0 ? (
                  filteredDocuments.map((doc) => (
                    <TableRow key={doc.id}>
                      <TableCell className="font-medium">{doc.name}</TableCell>
                      <TableCell><Badge variant="outline">{doc.type}</Badge></TableCell>
                      <TableCell>{doc.course}</TableCell>
                      <TableCell>{doc.academic_year}</TableCell>
                      <TableCell>{doc.uploadedAt}</TableCell>
                      <TableCell>
                        <div className="flex gap-2">
                          <Button 
                            variant="outline" 
                            size="icon" 
                            className="h-8 w-8" 
                            disabled={!doc.fileUrl}
                            onClick={() => doc.fileUrl && window.open(doc.fileUrl, '_blank')}
                          >
                            <Eye className="h-4 w-4" />
                          </Button>
                          <Button 
                            variant="outline" 
                            size="icon" 
                            className="h-8 w-8" 
                            disabled={!doc.downloadUrl && !doc.fileUrl}
                            onClick={() => {
                              const url = doc.downloadUrl || doc.fileUrl;
                              if (url) {
                                // use an invisible iframe or just window.location for downloads so we don't open blank tabs
                                const baseUrl = `${(api.defaults.baseURL || window.location.origin).replace(/\/$/, '')}/`;
                                window.location.href = new URL(url, baseUrl).href;
                              }
                            }}
                          >
                            <Download className="h-4 w-4" />
                          </Button>
                          {isAdmin && <Button variant="outline" size="icon" className="h-8 w-8 hover:bg-red-100 hover:text-red-600" onClick={() => { setDeleteId(doc.id); setIsDeleteOpen(true); }}>
                            <Trash2 className="h-4 w-4" />
                          </Button>}
                        </div>
                      </TableCell>
                    </TableRow>
                  ))
                ) : (
                  <TableRow>
                    <TableCell colSpan={6} className="h-32 text-center text-muted-foreground">ไม่พบข้อมูลเอกสารตามเงื่อนไขที่เลือก</TableCell>
                  </TableRow>
                )}
              </TableBody>
            </Table>
          </CardContent>
        </Card>
      </div>

      {/* Delete Dialog */}
      <Dialog open={isDeleteOpen} onOpenChange={setIsDeleteOpen}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>ยืนยันการลบ</DialogTitle>
            <DialogDescription>คุณแน่ใจหรือไม่ว่าต้องการลบเอกสารนี้? การลบจะไม่สามารถย้อนกลับได้</DialogDescription>
          </DialogHeader>
          <DialogFooter className="mt-4">
            <Button variant="secondary" onClick={() => setIsDeleteOpen(false)}>ยกเลิก</Button>
            <Button variant="destructive" onClick={handleDelete}>ลบ</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </>
  );
}
