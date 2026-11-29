import { useState, useEffect } from "react";
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from "@/components/ui/card";
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from "@/components/ui/table";
import { Badge } from "@/components/ui/badge";
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from "@/components/ui/select";
import { Calendar, User, FileEdit, Trash2, Plus, Shield, FileUp, FileDown } from "lucide-react";
import { useToast } from "@/hooks/use-toast";
import api from "@/lib/axios";
import { PageHeader } from "@/components/shared/PageHeader";
import { SearchInput } from "@/components/shared/SearchInput";
import { TableStateRow } from "@/components/shared/TableStateRow";

interface AuditEntry {
  id: string;
  timestamp: string;
  user: string;
  userRole: string;
  roleKey: "admin" | "teacher" | "student" | "other";
  action: "create" | "update" | "delete" | "role_change" | "export" | "import";
  resource: string;
  details: string;
  ipAddress: string;
}

const actionIcons: Record<AuditEntry["action"], React.ReactNode> = {
  create: <Plus className="h-4 w-4" />,
  update: <FileEdit className="h-4 w-4" />,
  delete: <Trash2 className="h-4 w-4" />,
  role_change: <Shield className="h-4 w-4" />,
  import: <FileDown className="h-4 w-4" />,
  export: <FileUp className="h-4 w-4" />,
};

const actionLabels: Record<AuditEntry["action"], string> = {
  create: "สร้าง",
  update: "แก้ไข",
  delete: "ลบ",
  role_change: "เปลี่ยน Role",
  import: "นำเข้าข้อมูล",
  export: "ส่งออกข้อมูล",
};

const actionColors: Record<AuditEntry["action"], string> = {
  create: "bg-success",
  update: "bg-blue",
  delete: "bg-destructive",
  role_change: "bg-yellow",
  import: "bg-lightpurple",
  export: "bg-orange",
};

export default function AuditLog() {
  const [logs, setLogs] = useState<AuditEntry[]>([]);
  const [searchQuery, setSearchQuery] = useState("");
  // ค่าว่าง = ไม่กรอง และให้ช่องเลือกแสดงชื่อหัวข้อ (Action / Role) แทนคำว่า "ทั้งหมด"
  const [actionFilter, setActionFilter] = useState("");
  const [roleFilter, setRoleFilter] = useState("");
  const { toast } = useToast();

  useEffect(() => {
    const fetchLogs = async () => {
      try {
        const response = await api.get("/index.php?page=get-audit-logs");
        if (Array.isArray(response.data)) {
          setLogs(response.data);
        } else {
          setLogs([]);
        }
      } catch (error) {
        toast({ title: "โหลดข้อมูล Audit Log ล้มเหลว", variant: "destructive" });
        setLogs([]);
      }
    };
    fetchLogs();
  }, [toast]);

  const filteredLogs = logs.filter((entry) => {
    const matchesSearch =
      entry.user.toLowerCase().includes(searchQuery.toLowerCase()) ||
      entry.details.toLowerCase().includes(searchQuery.toLowerCase()) ||
      entry.resource.toLowerCase().includes(searchQuery.toLowerCase());
    const matchesAction = actionFilter === "" || entry.action === actionFilter;
    // กรองด้วย roleKey ที่ backend ส่งมา (userRole เป็นคำภาษาไทยไว้แสดงผลเท่านั้น)
    const matchesRole = roleFilter === "" || entry.roleKey === roleFilter;
    return matchesSearch && matchesAction && matchesRole;
  });

  return (
    <div className="app-page">
      <PageHeader
        title="Audit Log"
        description="ประวัติการสร้าง แก้ไข และลบข้อมูลของผู้ใช้ทั้งหมด"
      />

      <Card className="app-section-card">
        <CardHeader>
          <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
            <div>
              <CardTitle>รายการ Audit Log</CardTitle>
              <CardDescription>แสดง {filteredLogs.length} รายการ</CardDescription>
            </div>
            <div className="flex flex-wrap gap-2">
              <SearchInput
                  placeholder="ค้นหา..."
                  className="pl-9 w-48"
                  value={searchQuery}
                  onChange={(e) => setSearchQuery(e.target.value)}
                />
              <Select value={actionFilter} onValueChange={(value) => setActionFilter(value === "all" ? "" : value)}>
                <SelectTrigger className="w-32">
                  <SelectValue placeholder="Action" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all">ทั้งหมด</SelectItem>
                  <SelectItem value="create">สร้าง</SelectItem>
                  <SelectItem value="update">แก้ไข</SelectItem>
                  <SelectItem value="delete">ลบ</SelectItem>
                  <SelectItem value="role_change">เปลี่ยน Role</SelectItem>
                  <SelectItem value="import">นำเข้าข้อมูล</SelectItem>
                  <SelectItem value="export">ส่งออกข้อมูล</SelectItem>
                </SelectContent>
              </Select>
              <Select value={roleFilter} onValueChange={(value) => setRoleFilter(value === "all" ? "" : value)}>
                <SelectTrigger className="w-32">
                  <SelectValue placeholder="Role" />
                </SelectTrigger>
                <SelectContent>
                  <SelectItem value="all">ทั้งหมด</SelectItem>
                  <SelectItem value="admin">Admin</SelectItem>
                  <SelectItem value="teacher">อาจารย์</SelectItem>
                  <SelectItem value="student">นักศึกษา</SelectItem>
                  <SelectItem value="other">ยังไม่กำหนดบทบาท</SelectItem>
                </SelectContent>
              </Select>
            </div>
          </div>
        </CardHeader>
        <CardContent>
          <Table>
            <TableHeader>
              <TableRow>
                <TableHead>เวลา</TableHead>
                <TableHead className="w-40 min-w-40">ผู้ใช้</TableHead>
                <TableHead>การกระทำ</TableHead>
                <TableHead>รายละเอียด</TableHead>
                <TableHead>IP Address</TableHead>
              </TableRow>
            </TableHeader>
            <TableBody>
              {filteredLogs.length === 0 ? (
                <TableStateRow colSpan={5} className="py-6">
                  ไม่มีประวัติการใช้งาน
                </TableStateRow>
              ) : (
                filteredLogs.map((entry) => (
                  <TableRow key={entry.id}>
                    <TableCell className="text-muted-foreground whitespace-nowrap">
                      <div className="flex items-center gap-2">
                        <Calendar className="h-4 w-4" />
                        {entry.timestamp}
                      </div>
                    </TableCell>
                    <TableCell>
                      <div className="flex items-center gap-2">
                        <User className="h-4 w-4 text-muted-foreground" />
                        <div>
                          <p className="font-medium">{entry.user}</p>
                          <Badge variant="outline" className="text-xs">{entry.userRole}</Badge>
                        </div>
                      </div>
                    </TableCell>
                    <TableCell>
                      <Badge className={`gap-1 whitespace-nowrap ${actionColors[entry.action]}`}>
                        {actionIcons[entry.action]}
                        {actionLabels[entry.action]}
                      </Badge>
                    </TableCell>
                    <TableCell>
                      <span className="text-muted-foreground">[{entry.resource}]</span> {entry.details}
                    </TableCell>
                    <TableCell className="text-muted-foreground font-mono text-sm">{entry.ipAddress}</TableCell>
                  </TableRow>
                ))
              )}
            </TableBody>
          </Table>
        </CardContent>
      </Card>
    </div>
  );
}
