import React, { useEffect } from 'react';
import { Routes, Route, Navigate, useLocation } from 'react-router-dom';
import { useDispatch, useSelector } from 'react-redux';
import { fetchMe, fetchSettings, logoutUser } from './features/auth/authSlice';

// Pages
import LandingPage from './components/pages/Landing';
import CoursesPage, { CourseDetailPage } from './components/pages/Courses';
import NewsPage, { NewsDetailPage } from './components/pages/News';
import ProgramDetailPage from './components/pages/Program';
import LoginPage from './components/pages/Login';
import RegisterPage from './components/pages/Register';
import DashboardPage from './components/pages/Dashboard';
import CbtPage from './components/pages/Cbt';
import ForumPage, { ForumDetailPage } from './components/pages/Forum';
import ElearningPage from './components/pages/Elearning';
import AdminLandingPage from './components/pages/Admin/Landing';
import AdminUsersPage from './components/pages/Admin/Users';
import AdminClassLevelsPage from './components/pages/Admin/ClassLevels';
import AdminTopCampusesPage from './components/pages/Admin/TopCampuses';
import AdminNewsPage, { AdminNewsFormPage } from './components/pages/Admin/News';
import AdminLiveChatPage from './components/pages/Admin/LiveChat';
import LiveChatWidget from './components/organisms/LiveChatWidget';
import AdminElearningPage, { AdminElearningCurriculumPage } from './components/pages/Admin/Elearning';
import AdminCourseFormPage from "./components/pages/Admin/Elearning/AdminCourseFormPage";
import AdminLessonFormPage from "./components/pages/Admin/Elearning/AdminLessonFormPage";
import { AdminCbtPage, AdminExamQuestionsPage } from './components/pages/Admin/Cbt';
import AdminRolesPage from './components/pages/Admin/Roles';
import AdminSettingsPage from './components/pages/Admin/Settings/AdminSettingsPage';
import AdminLearningPackagePage from './components/pages/Admin/LearningPackage/AdminLearningPackagePage';
import AdminLearningPackageDetailPage from './components/pages/Admin/LearningPackage/AdminLearningPackageDetailPage';
import AdminLearningPackageFormPage from './components/pages/Admin/LearningPackage/AdminLearningPackageFormPage';
import AdminSchoolsPage from './components/pages/Admin/Schools';
import AdminSchoolDetailPage from './components/pages/Admin/Schools/Detail';
import AdminUserDetailPage from './components/pages/Admin/Users/Detail';
import AdminAuditPage from './components/pages/Admin/Audit/AdminAuditPage';
import AdminReportPage from './components/pages/Admin/Reports/AdminReportPage';
import AdminSchoolStudentsPage from './components/pages/Admin/Reports/AdminSchoolStudentsPage';
import AdminGuidePage from './components/pages/Admin/Guide/AdminGuidePage';
import SchoolAdminStudentsPage from './components/pages/SchoolAdmin/Students';
import SchoolAdminProfilePage from './components/pages/SchoolAdmin/Profile';
import ProfilePage from './components/pages/Profile';

// Route guard — redirects to /login if no token
function PrivateRoute({ children }) {
  const { token, user } = useSelector((s) => s.auth);
  if (!token) return <Navigate to="/login" replace />;
  return children;
}

// Redirect if already logged in
function GuestRoute({ children }) {
  const { token, user } = useSelector((s) => s.auth);
  if (token && user) return <Navigate to="/dashboard" replace />;
  return children;
}

import SessionManager from './components/utils/SessionManager';

export default function App() {
  const dispatch = useDispatch();
  const token = useSelector((s) => s.auth.token);

  // Restore user from token on mount
  useEffect(() => {
    dispatch(fetchSettings());
    
    if (token) {
      // Check if session is still valid
      const lastActivity = localStorage.getItem('lastActivity');
      if (lastActivity) {
        const idleTime = Date.now() - parseInt(lastActivity, 10);
        // 55 minutes logout threshold
        if (idleTime > 55 * 60 * 1000) {
          dispatch(logoutUser());
          localStorage.removeItem('lastActivity');
          return;
        }
      }
      dispatch(fetchMe());
    }
  }, []);

  return (
    <SessionManager>
      <Routes>
      {/* Public routes */}
      <Route path="/" element={<LandingPage />} />
      <Route path="/kursus" element={<CoursesPage />} />
      <Route path="/kursus/:slug" element={<CourseDetailPage />} />
      <Route path="/berita" element={<NewsPage />} />
      <Route path="/berita/:slug" element={<NewsDetailPage />} />
      <Route path="/program/:slug" element={<ProgramDetailPage />} />

      {/* Guest routes */}
      <Route path="/login" element={<GuestRoute><LoginPage /></GuestRoute>} />
      <Route path="/daftar" element={<GuestRoute><RegisterPage /></GuestRoute>} />

      {/* Protected routes */}
      <Route path="/dashboard" element={<PrivateRoute><DashboardPage /></PrivateRoute>} />
      <Route path="/cbt" element={<PrivateRoute><CbtPage /></PrivateRoute>} />
      <Route path="/elearning" element={<PrivateRoute><ElearningPage /></PrivateRoute>} />
      <Route path="/elearning/:courseSlug" element={<PrivateRoute><ElearningPage /></PrivateRoute>} />
      <Route path="/forum" element={<PrivateRoute><ForumPage /></PrivateRoute>} />
      <Route path="/forum/:id" element={<PrivateRoute><ForumDetailPage /></PrivateRoute>} />
      <Route path="/profile" element={<PrivateRoute><ProfilePage /></PrivateRoute>} />

      {/* Admin routes */}
      <Route path="/admin/landing" element={<PrivateRoute><AdminLandingPage /></PrivateRoute>} />
      <Route path="/admin/users" element={<PrivateRoute><AdminUsersPage /></PrivateRoute>} />
      <Route path="/admin/class-levels" element={<PrivateRoute><AdminClassLevelsPage /></PrivateRoute>} />
      <Route path="/admin/top-campuses" element={<PrivateRoute><AdminTopCampusesPage /></PrivateRoute>} />
      <Route path="/admin/news" element={<PrivateRoute><AdminNewsPage /></PrivateRoute>} />
      <Route path="/admin/news/create" element={<PrivateRoute><AdminNewsFormPage /></PrivateRoute>} />
      <Route path="/admin/news/:id/edit" element={<PrivateRoute><AdminNewsFormPage /></PrivateRoute>} />
      <Route path="/admin/live-chat" element={<PrivateRoute><AdminLiveChatPage /></PrivateRoute>} />
      <Route path="/admin/users/:id" element={<PrivateRoute><AdminUserDetailPage /></PrivateRoute>} />
      <Route path="/admin/elearning" element={<PrivateRoute><AdminElearningPage /></PrivateRoute>} />
      <Route path="/admin/elearning/courses/create" element={<PrivateRoute><AdminCourseFormPage /></PrivateRoute>} />
      <Route path="/admin/elearning/courses/:courseId/edit" element={<PrivateRoute><AdminCourseFormPage /></PrivateRoute>} />
      <Route path="/admin/elearning/courses/:courseId/curriculum" element={<PrivateRoute><AdminElearningCurriculumPage /></PrivateRoute>} />
      <Route path="/admin/elearning/courses/:courseId/modules/:moduleId/lessons/create" element={<PrivateRoute><AdminLessonFormPage /></PrivateRoute>} />
      <Route path="/admin/elearning/courses/:courseId/modules/:moduleId/lessons/:lessonId/edit" element={<PrivateRoute><AdminLessonFormPage /></PrivateRoute>} />
      <Route path="/admin/cbt" element={<PrivateRoute><AdminCbtPage /></PrivateRoute>} />
      <Route path="/admin/cbt/:examId/questions" element={<PrivateRoute><AdminExamQuestionsPage /></PrivateRoute>} />
      <Route path="/admin/roles" element={<PrivateRoute><AdminRolesPage /></PrivateRoute>} />
      <Route path="/admin/settings" element={<PrivateRoute><AdminSettingsPage /></PrivateRoute>} />
      <Route path="/admin/learning-packages" element={<PrivateRoute><AdminLearningPackagePage /></PrivateRoute>} />
      <Route path="/admin/learning-packages/create" element={<PrivateRoute><AdminLearningPackageFormPage /></PrivateRoute>} />
      <Route path="/admin/learning-packages/:id/edit" element={<PrivateRoute><AdminLearningPackageFormPage /></PrivateRoute>} />
      <Route path="/admin/learning-packages/:id" element={<PrivateRoute><AdminLearningPackageDetailPage /></PrivateRoute>} />
      <Route path="/admin/schools" element={<PrivateRoute><AdminSchoolsPage /></PrivateRoute>} />
      <Route path="/admin/schools/:id" element={<PrivateRoute><AdminSchoolDetailPage /></PrivateRoute>} />
      <Route path="/admin/audit" element={<PrivateRoute><AdminAuditPage /></PrivateRoute>} />
      <Route path="/admin/reports" element={<PrivateRoute><AdminReportPage /></PrivateRoute>} />
      <Route path="/admin/reports/schools/:id" element={<PrivateRoute><AdminSchoolStudentsPage /></PrivateRoute>} />
      <Route path="/admin/guide" element={<PrivateRoute><AdminGuidePage /></PrivateRoute>} />

      {/* School Admin routes */}
      <Route path="/school-admin/students" element={<PrivateRoute><SchoolAdminStudentsPage /></PrivateRoute>} />
      <Route path="/school-admin/profile" element={<PrivateRoute><SchoolAdminProfilePage /></PrivateRoute>} />

      {/* Fallback */}
      <Route path="*" element={<Navigate to="/" replace />} />
      </Routes>
      <LiveChatWidget />
    </SessionManager>
  );
}
