import { apiRequest } from "./client";

export type AttendanceDayRow = {
  labour_contractor_id: number;
  name: string;
  trade: string | null;
  mobile: string | null;
  attendance_id: number | null;
  headcount: number | null;
  remarks: string | null;
  logged_by: string | null;
  updated_at: string | null;
};

export type AttendanceListRow = {
  id: number;
  attendance_date: string;
  headcount: number;
  remarks: string | null;
  contractor: { id: number; name: string; trade: string | null } | null;
  logged_by: string | null;
  updated_at: string | null;
};

export function fetchAttendanceDay(token: string, date?: string) {
  const search = new URLSearchParams();
  if (date) search.set("date", date);
  const q = search.toString();
  return apiRequest<{
    date: string;
    total_headcount: number;
    contractors_marked: number;
    contractors_total: number;
    data: AttendanceDayRow[];
  }>(`/labour-attendance/day${q ? `?${q}` : ""}`, { token });
}

export function fetchAttendanceRange(token: string, from: string, to: string) {
  const search = new URLSearchParams({ from, to });
  return apiRequest<{
    from: string;
    to: string;
    total_headcount: number;
    data: AttendanceListRow[];
  }>(`/labour-attendance?${search}`, { token });
}

export function saveAttendance(
  token: string,
  body: {
    labour_contractor_id: number;
    attendance_date: string;
    headcount: number;
    remarks?: string;
  },
) {
  return apiRequest<{ data: AttendanceListRow; message: string }>("/labour-attendance", {
    token,
    method: "POST",
    body: JSON.stringify(body),
  });
}
