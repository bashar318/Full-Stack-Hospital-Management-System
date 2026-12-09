// Defines the navigation links, role visibility, and SVG icons used by auth-nav.js.
export const navLinks = [
  { label: 'Dashboard', href: '../dashboard/dashboard.html', icon: 'grid' },
  { label: 'Patients', href: '../patients/patients.html', icon: 'people', roles: 'Administrator,Receptionist,Doctor' },
  { label: 'Appointments', href: '../appointments/appointments.html', icon: 'calendar', roles: 'Administrator,Receptionist,Doctor' },
  { label: 'Medical Records', href: '../records/records.html', icon: 'records', roles: 'Administrator,Doctor' },
  { label: 'Doctors', href: '../doctors/doctors.html', icon: 'doctor', roles: 'Administrator,Receptionist,Doctor' },
  { label: 'Departments', href: '../departments/departments.html', icon: 'building', roles: 'Administrator,Receptionist,Doctor' },
  { label: 'Users', href: '../users/users.html', icon: 'users', roles: 'Administrator' },
  { label: 'Our Doctors', href: '../public/our-doctors.html', icon: 'globe', isPublic: true }
];

export const navIcons = {
  grid: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>',
  people: '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/>',
  calendar: '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/>',
  records: '<path d="M5 3h12l3 3v15H5z"/><path d="M15 3v5h5M8 13h8M8 17h8"/>',
  doctor: '<path d="M8 3v5a4 4 0 0 0 8 0V3M6 3h4M14 3h4"/><path d="M12 12v2a4 4 0 0 0 8 0v-1"/><circle cx="20" cy="11" r="1"/><path d="M7 21h10"/>',
  building: '<rect x="4" y="3" width="16" height="18" rx="2"/><path d="M9 21v-4h6v4M8 7h2M14 7h2M8 11h2M14 11h2"/>',
  users: '<path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M20 8v6M17 11h6"/>',
  globe: '<circle cx="12" cy="12" r="10"/><path d="M2 12h20M12 2a15 15 0 0 1 0 20M12 2a15 15 0 0 0 0 20"/>',
  menu: '<path d="M4 6h16M4 12h16M4 18h16"/>'
};
