import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router';
import { Capacitor } from '@capacitor/core';
import { useAuthStore } from '../stores/auth';

const routes: RouteRecordRaw[] = [
  {
    path: '/',
    name: 'landing',
    component: () => import('../views/LandingView.vue'),
    meta: { layout: 'landing' },
  },
  {
    path: '/profil',
    name: 'landing-profile',
    component: () => import('../views/landing/LandingProfileView.vue'),
    meta: { layout: 'landing' },
  },
  {
    path: '/pendidikan',
    name: 'landing-education',
    component: () => import('../views/landing/LandingEducationView.vue'),
    meta: { layout: 'landing' },
  },
  {
    path: '/ekstrakurikuler',
    redirect: '/pendidikan#ekstrakurikuler',
  },
  {
    path: '/artikel',
    name: 'landing-articles',
    component: () => import('../views/landing/LandingArticlesView.vue'),
    meta: { layout: 'landing' },
  },
  {
    path: '/artikel/:id',
    name: 'landing-article-detail',
    component: () => import('../views/landing/LandingArticleDetailView.vue'),
    meta: { layout: 'landing' },
  },
  {
    path: '/galeri',
    name: 'landing-gallery',
    component: () => import('../views/landing/LandingGalleryView.vue'),
    meta: { layout: 'landing' },
  },
  {
    path: '/prestasi',
    redirect: '/artikel?kategori=Prestasi',
  },
  {
    path: '/prestasi/:id',
    redirect: (to) => `/artikel/${to.params.id}`,
  },
  {
    path: '/spmb',
    name: 'landing-spmb',
    component: () => import('../views/landing/LandingSpmbView.vue'),
    meta: { layout: 'landing' },
  },
  {
    path: '/ppdb',
    name: 'landing-ppdb',
    component: () => import('../views/landing/PpdbOnlineView.vue'),
    meta: { layout: 'landing' },
  },
  {
    path: '/ppdb-online',
    redirect: '/ppdb',
  },
  {
    path: '/spmb/daftar',
    redirect: '/ppdb',
  },
  {
    path: '/ppdb-management',
    name: 'ppdb-management',
    component: () => import('../views/PpdbManagementView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin', 'pengawas'] },
  },
  {
    path: '/ppdb-admin',
    redirect: '/ppdb-management',
  },
  {
    path: '/home',
    redirect: '/',
  },
  {
    path: '/login',
    name: 'login',
    component: () => import('../views/LoginView.vue'),
    meta: { guest: true },
  },
  {
    path: '/dashboard',
    name: 'dashboard',
    component: () => import('../views/DashboardView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin', 'pengawas'] },
  },
  {
    path: '/students',
    name: 'students',
    component: () => import('../views/StudentsView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin', 'guru', 'pengawas'] },
  },
  {
    path: '/teachers',
    name: 'teachers',
    component: () => import('../views/TeachersView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin', 'pengawas'] },
  },
  {
    path: '/guardians',
    name: 'guardians',
    component: () => import('../views/GuardiansView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin', 'pengawas'] },
  },
  {
    path: '/classes-schedules',
    name: 'classes-schedules',
    component: () => import('../views/ClassesAndSchedulesView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin', 'guru', 'wali', 'pengawas'] },
  },
  {
    path: '/calendar',
    redirect: '/classes-schedules?tab=calendar',
  },
  {
    path: '/kalender-akademik',
    redirect: '/classes-schedules?tab=calendar',
  },
  {
    path: '/jurnal-harian-guru',
    name: 'jurnal-harian-guru',
    component: () => import('../views/TeacherDailyJournalView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin', 'guru', 'pengawas'] },
  },
  {
    path: '/rekap-jurnal-guru',
    name: 'rekap-jurnal-guru',
    component: () => import('../views/TeacherJournalArchiveView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin', 'pengawas'] },
  },
  {
    path: '/my-schedule',
    name: 'my-schedule',
    component: () => import('../views/MyScheduleView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin', 'guru'] },
  },
  {
    path: '/excel-imports',
    name: 'excel-imports',
    component: () => import('../views/ExcelImportView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin'] },
  },
  {
    path: '/presensi',
    name: 'presensi',
    component: () => import('../views/AttendanceView.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/profile',
    name: 'profile',
    component: () => import('../views/ProfileView.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/attendance-management',
    name: 'attendance-management',
    component: () => import('../views/AttendanceManagementView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin', 'pengawas'] },
  },
  {
    path: '/admin-attendance-control',
    name: 'admin-attendance-control',
    component: () => import('../views/AdminAttendanceControlView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin'] },
  },
  {
    path: '/my-attendance-history',
    name: 'my-attendance-history',
    component: () => import('../views/MyAttendanceHistoryView.vue'),
    meta: { requiresAuth: true, role: ['guru', 'kepala_sekolah', 'staf_admin'] },
  },
  {
    path: '/announcements',
    name: 'announcements',
    component: () => import('../views/AnnouncementsView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin', 'guru', 'wali', 'pengawas'] },
  },
  {
    path: '/progress-activities',
    name: 'progress-activities',
    component: () => import('../views/ProgressAndActivitiesView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin', 'guru', 'pengawas'] },
  },
  {
    path: '/kelompok-tahfidz',
    name: 'kelompok-tahfidz',
    component: () => import('../views/TahfidzGroupsView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin', 'guru', 'pengawas'] },
  },
  {
    path: '/buku-nilai',
    name: 'buku-nilai',
    component: () => import('../views/GradeBookView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin', 'guru', 'pengawas'] },
  },
  {
    path: '/rapor',
    name: 'rapor',
    component: () => import('../views/ReportCardView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin', 'guru', 'pengawas'] },
  },
  {
    path: '/rapor-aksi',
    name: 'rapor-aksi',
    component: () => import('../views/RaporAksiView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin', 'guru', 'pengawas'] },
  },
  {
    path: '/rapor-diniyah',
    name: 'rapor-diniyah',
    component: () => import('../views/RaporDiniyahView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin', 'guru', 'pengawas'] },
  },
  {
    path: '/observations',
    name: 'observations',
    component: () => import('../views/ObservationNotesView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin', 'guru', 'pengawas'] },
  },
  {
    path: '/bk-monitoring',
    name: 'bk-monitoring',
    component: () => import('../views/BkMonitoringView.vue'),
    meta: { requiresAuth: true, requiresBkAccess: true, role: ['guru'] },
  },
  {
    path: '/finance',
    name: 'finance',
    component: () => import('../views/FinanceView.vue'),
    meta: { requiresAuth: true, checkPermission: 'finance', role: ['kepala_sekolah', 'staf_admin', 'guru', 'pengawas'] },
  },
  {
    path: '/assets',
    name: 'assets',
    component: () => import('../views/AssetsView.vue'),
    meta: { requiresAuth: true, checkPermission: 'tu', role: ['kepala_sekolah', 'staf_admin', 'guru', 'pengawas'] },
  },
  {
    path: '/organization-structure',
    name: 'organization-structure',
    component: () => import('../views/OrganizationStructureView.vue'),
    meta: { requiresAuth: true },
  },
  {
    path: '/users-settings',
    name: 'users-settings',
    component: () => import('../views/UsersAndSettingsView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin'] },
  },
  {
    path: '/cms',
    name: 'cms',
    component: () => import('../views/CmsView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin'] },
  },
  {
    path: '/portal-wali',
    name: 'portal-wali',
    component: () => import('../views/ParentPortalView.vue'),
    meta: { requiresAuth: true, role: ['wali'] },
  },
  {
    path: '/backup',
    name: 'backup',
    component: () => import('../views/BackupView.vue'),
    meta: { requiresAuth: true, role: ['kepala_sekolah', 'staf_admin'] },
  },
  {
    path: '/:pathMatch(.*)*',
    redirect: '/',
  },
];

const router = createRouter({
  history: createWebHistory(),
  routes,
});

router.beforeEach((to, _from, next) => {
  const auth = useAuthStore();

  // Khusus aplikasi mobile APK (Capacitor): lewati landing page publik dan langsung arahkan ke login atau dashboard
  if (Capacitor.isNativePlatform() && to.path === '/') {
    if (auth.isAuthenticated) {
      if (auth.isAdmin || auth.isPengawas) return next({ name: 'dashboard' });
      if (auth.isGuru) return next({ name: 'presensi' });
      if (auth.isWali) return next({ name: 'portal-wali' });
      return next({ name: 'dashboard' });
    }
    return next({ name: 'login' });
  }

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return next({ name: 'login' });
  }

  if (to.meta.guest && auth.isAuthenticated) {
    if (auth.isAdmin || auth.isPengawas) return next({ name: 'dashboard' });
    if (auth.isGuru) return next({ name: 'presensi' });
    if (auth.isWali) return next({ name: 'portal-wali' });
    return next({ name: 'dashboard' });
  }

  if (to.meta.requiresBkAccess && !auth.canAccessBkMonitoring) {
    if (auth.isAdmin) return next({ name: 'dashboard' });
    if (auth.isGuru) return next({ name: 'observations' });
    return next({ name: 'dashboard' });
  }

  if (to.meta.requiresGuruBk && !auth.isGuruBk) {
    if (auth.isAdmin) return next({ name: 'dashboard' });
    if (auth.isGuru) return next({ name: 'observations' });
    return next({ name: 'dashboard' });
  }

  if (to.meta.checkPermission === 'finance' && !auth.canAccessFinance) {
    if (auth.isGuru) return next({ name: 'presensi' });
    if (auth.isWali) return next({ name: 'portal-wali' });
    return next({ name: 'dashboard' });
  }

  if (to.meta.checkPermission === 'tu' && !auth.canAccessTu) {
    if (auth.isGuru) return next({ name: 'presensi' });
    if (auth.isWali) return next({ name: 'portal-wali' });
    return next({ name: 'dashboard' });
  }

  if (to.meta.role && Array.isArray(to.meta.role)) {
    const allowedRoles = to.meta.role as string[];
    const userRole = auth.user?.role;
    if (userRole && !allowedRoles.includes(userRole)) {
      if (auth.isGuru) return next({ name: 'presensi' });
      if (auth.isWali) return next({ name: 'portal-wali' });
      return next({ name: 'dashboard' });
    }
  }

  next();
});

export default router;
