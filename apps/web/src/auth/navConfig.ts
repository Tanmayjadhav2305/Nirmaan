import type { RoleCode } from "./types";

export type NavItem = {
  label: string;
  path: string;
  roles: RoleCode[];
};

export type NavSection = {
  title: string;
  items: NavItem[];
};

/** Role-filtered sidebar — matches PRD IA */
export const NAV_SECTIONS: NavSection[] = [
  {
    title: "",
    items: [
      {
        label: "Dashboard",
        path: "/",
        roles: ["ks", "ps", "mc"],
      },
    ],
  },
  {
    title: "Materials",
    items: [
      { label: "Deliveries", path: "/materials/deliveries", roles: ["ks", "mc"] },
      {
        label: "Supplier bills",
        path: "/materials/bills",
        roles: ["ks", "mc"],
      },
      {
        label: "Agreed rates",
        path: "/materials/rates",
        roles: ["ks", "mc"],
      },
      {
        label: "Reconciliation",
        path: "/materials/reconciliation",
        roles: ["ks", "mc"],
      },
      {
        label: "Customer money",
        path: "/materials/customer-money",
        roles: ["ks", "mc"],
      },
    ],
  },
  {
    title: "Customers",
    items: [
      { label: "Enquiries", path: "/customers/enquiries", roles: ["ps", "mc"] },
      { label: "Bookings", path: "/customers/bookings", roles: ["ps", "mc", "ks"] },
      {
        label: "Follow-ups",
        path: "/customers/follow-ups",
        roles: ["ps", "mc"],
      },
    ],
  },
  {
    title: "After-sales",
    items: [
      { label: "Complaints", path: "/complaints", roles: ["ps", "mc"] },
      { label: "WhatsApp inbox", path: "/whatsapp", roles: ["ps", "mc"] },
    ],
  },
  {
    title: "Settings",
    items: [
      { label: "Users & masters", path: "/settings", roles: ["mc", "ks"] },
    ],
  },
];
