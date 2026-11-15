import { Navigate, Route, Routes } from "react-router-dom";
import { useAuth } from "./auth/AuthContext";
import { AppShell } from "./layouts/AppShell";
import { AgreedRatesPage } from "./pages/AgreedRatesPage";
import { BillsPage } from "./pages/BillsPage";
import {
  BookingDetailPage,
  BookingsPage,
  NewBookingPage,
} from "./pages/BookingsPage";
import { DeliveriesPage } from "./pages/DeliveriesPage";
import { EnquiriesPage } from "./pages/EnquiriesPage";
import {
  ComplaintDetailPage,
  ComplaintsPage,
  NewComplaintPage,
} from "./pages/ComplaintsPage";
import { CustomerMoneyPage } from "./pages/CustomerMoneyPage";
import { DashboardPage } from "./pages/DashboardPage";
import { FollowUpsPage } from "./pages/FollowUpsPage";
import { LoginPage } from "./pages/LoginPage";
import { ReconciliationPage } from "./pages/ReconciliationPage";
import { SettingsPage } from "./pages/SettingsPage";
import { WhatsAppInboxPage } from "./pages/WhatsAppInboxPage";

function RequireAuth({ children }: { children: React.ReactNode }) {
  const { isAuthenticated } = useAuth();
  if (!isAuthenticated) return <Navigate to="/login" replace />;
  return children;
}

export default function App() {
  return (
    <Routes>
      <Route path="/login" element={<LoginPage />} />
      <Route
        path="/"
        element={
          <RequireAuth>
            <AppShell />
          </RequireAuth>
        }
      >
        <Route index element={<DashboardPage />} />
        <Route path="materials/deliveries" element={<DeliveriesPage />} />
        <Route path="materials/bills" element={<BillsPage />} />
        <Route path="materials/rates" element={<AgreedRatesPage />} />
        <Route path="materials/reconciliation" element={<ReconciliationPage />} />
        <Route path="materials/customer-money" element={<CustomerMoneyPage />} />
        <Route path="customers/enquiries" element={<EnquiriesPage />} />
        <Route path="customers/bookings" element={<BookingsPage />} />
        <Route path="customers/bookings/new" element={<NewBookingPage />} />
        <Route path="customers/bookings/:id" element={<BookingDetailPage />} />
        <Route path="customers/follow-ups" element={<FollowUpsPage />} />
        <Route path="complaints" element={<ComplaintsPage />} />
        <Route path="complaints/new" element={<NewComplaintPage />} />
        <Route path="complaints/:id" element={<ComplaintDetailPage />} />
        <Route path="whatsapp" element={<WhatsAppInboxPage />} />
        <Route path="settings" element={<SettingsPage />} />
      </Route>
      <Route path="*" element={<Navigate to="/" replace />} />
    </Routes>
  );
}
