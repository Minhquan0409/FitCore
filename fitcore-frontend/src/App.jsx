import { Route, Routes } from 'react-router';
import { AuthProvider } from './auth/AuthContext';
import HomeGate from './auth/HomeGate';
import { GuestOnly, RequireAuth, RequireRole } from './auth/RouteGuards';
import AppLayout from './layouts/AppLayout';
import Accounts from './pages/admin/Accounts';
import ActivityLogs from './pages/admin/ActivityLogs';
import Attendances from './pages/admin/Attendances';
import ClassSessions from './pages/admin/ClassSessions';
import GymClasses from './pages/admin/GymClasses';
import MemberDetail from './pages/admin/MemberDetail';
import Messages from './pages/admin/Messages';
import Members from './pages/admin/Members';
import PayrollDetail from './pages/admin/PayrollDetail';
import Payments from './pages/admin/Payments';
import Payrolls from './pages/admin/Payrolls';
import Plans from './pages/admin/Plans';
import Reports from './pages/admin/Reports';
import TrainerAttendance from './pages/admin/TrainerAttendance';
import TrainerDetail from './pages/admin/TrainerDetail';
import Trainers from './pages/admin/Trainers';
import ForgotPassword from './pages/auth/ForgotPassword';
import Login from './pages/auth/Login';
import Register from './pages/auth/Register';
import ResetPassword from './pages/auth/ResetPassword';
import Dashboard from './pages/Dashboard';
import Announcements from './pages/staff/Announcements';
import Exercises from './pages/staff/Exercises';
import MemberCare from './pages/staff/MemberCare';
import PtSchedule from './pages/staff/PtSchedule';
import MyPayslips from './pages/trainer/MyPayslips';
import TrainerMembers from './pages/trainer/TrainerMembers';
import TrainerSchedule from './pages/trainer/TrainerSchedule';
import Checkout from './pages/member/Checkout';
import MyAttendance from './pages/member/MyAttendance';
import MyClasses from './pages/member/MyClasses';
import MyMembership from './pages/member/MyMembership';
import MyMessages from './pages/member/MyMessages';
import MyNutrition from './pages/member/MyNutrition';
import MyProgress from './pages/member/MyProgress';
import MyPt from './pages/member/MyPt';
import MyWorkout from './pages/member/MyWorkout';
import NotFound from './pages/NotFound';
import Notifications from './pages/Notifications';
import PaymentReceipt from './pages/PaymentReceipt';
import Profile from './pages/Profile';
import UiLibrary from './pages/UiLibrary';

const adminPages = [
    { path: '/admin/members', title: 'Hội viên', element: <Members /> },
    { path: '/admin/members/:id', title: 'Chi tiết hội viên', element: <MemberDetail /> },
    { path: '/admin/members/:id/care', title: 'Kế hoạch và tiến độ', element: <MemberCare /> },
    { path: '/admin/messages/:memberId?', title: 'Tin nhắn', element: <Messages /> },
    { path: '/admin/trainers', title: 'Huấn luyện viên', element: <Trainers /> },
    { path: '/admin/trainers/:id', title: 'Chi tiết huấn luyện viên', element: <TrainerDetail /> },
    { path: '/admin/plans', title: 'Gói tập', element: <Plans /> },
    { path: '/admin/payments', title: 'Thanh toán', element: <Payments /> },
    { path: '/admin/trainer-attendance', title: 'Chấm công', element: <TrainerAttendance /> },
    { path: '/admin/payrolls', title: 'Bảng lương', element: <Payrolls /> },
    { path: '/admin/payrolls/:id', title: 'Bảng lương', element: <PayrollDetail /> },
    { path: '/admin/attendances', title: 'Điểm danh', element: <Attendances /> },
    { path: '/admin/classes', title: 'Bộ môn', element: <GymClasses /> },
    { path: '/admin/class-sessions', title: 'Lịch lớp', element: <ClassSessions /> },
    { path: '/admin/reports', title: 'Báo cáo', element: <Reports /> },
    { path: '/admin/accounts', title: 'Tài khoản', element: <Accounts /> },
    { path: '/admin/activity-logs', title: 'Nhật ký thao tác', element: <ActivityLogs /> },
];

export default function App() {
    return (
        <AuthProvider>
            <Routes>
                <Route element={<GuestOnly />}>
                    <Route path="/login" element={<Login />} />
                    <Route path="/register" element={<Register />} />
                    <Route path="/forgot-password" element={<ForgotPassword />} />
                </Route>
                {/* Liên kết trong email mở được cả khi đang đăng nhập. */}
                <Route path="/reset-password" element={<ResetPassword />} />

                <Route element={<HomeGate />}>
                    <Route element={<AppLayout title="Tổng quan" />}>
                        <Route path="/" element={<Dashboard />} />
                    </Route>
                </Route>

                <Route element={<RequireAuth />}>
                    {/* Trang in: không bọc AppLayout. */}
                    <Route element={<RequireRole roles={['admin', 'member']} />}>
                        <Route path="/payments/:id/receipt" element={<PaymentReceipt />} />
                    </Route>
                    <Route element={<AppLayout title="Hồ sơ cá nhân" />}>
                        <Route path="/profile" element={<Profile />} />
                    </Route>
                    <Route element={<AppLayout title="Gói tập của tôi" />}>
                        <Route element={<RequireRole roles={['member']} />}>
                            <Route path="/my/membership" element={<MyMembership />} />
                        </Route>
                    </Route>
                    <Route element={<AppLayout title="Lịch PT" />}>
                        <Route element={<RequireRole roles={['member']} />}>
                            <Route path="/my/pt" element={<MyPt />} />
                        </Route>
                    </Route>
                    <Route element={<AppLayout title="Thanh toán" />}>
                        <Route element={<RequireRole roles={['member']} />}>
                            <Route path="/my/checkout" element={<Checkout />} />
                        </Route>
                    </Route>
                    <Route element={<AppLayout title="Điểm danh của tôi" />}>
                        <Route element={<RequireRole roles={['member']} />}>
                            <Route path="/my/attendance" element={<MyAttendance />} />
                        </Route>
                    </Route>
                    <Route element={<AppLayout title="Lớp học" />}>
                        <Route element={<RequireRole roles={['member']} />}>
                            <Route path="/my/classes" element={<MyClasses />} />
                        </Route>
                    </Route>
                    <Route element={<AppLayout title="Kế hoạch tập luyện" />}>
                        <Route element={<RequireRole roles={['member']} />}>
                            <Route path="/my/workout" element={<MyWorkout />} />
                        </Route>
                    </Route>
                    <Route element={<AppLayout title="Dinh dưỡng" />}>
                        <Route element={<RequireRole roles={['member']} />}>
                            <Route path="/my/nutrition" element={<MyNutrition />} />
                        </Route>
                    </Route>
                    <Route element={<AppLayout title="Tiến độ" />}>
                        <Route element={<RequireRole roles={['member']} />}>
                            <Route path="/my/progress" element={<MyProgress />} />
                        </Route>
                    </Route>
                    <Route element={<AppLayout title="Hội viên của tôi" />}>
                        <Route element={<RequireRole roles={['trainer']} />}>
                            <Route path="/trainer/members" element={<TrainerMembers />} />
                            <Route path="/trainer/members/:id" element={<MemberCare />} />
                        </Route>
                    </Route>
                    <Route element={<AppLayout title="Lịch dạy" />}>
                        <Route element={<RequireRole roles={['trainer']} />}>
                            <Route path="/trainer/schedule" element={<TrainerSchedule />} />
                        </Route>
                    </Route>
                    <Route element={<AppLayout title="Lương của tôi" />}>
                        <Route element={<RequireRole roles={['trainer']} />}>
                            <Route path="/trainer/payslips" element={<MyPayslips />} />
                        </Route>
                    </Route>
                    <Route element={<AppLayout title="Tin nhắn" />}>
                        <Route element={<RequireRole roles={['member']} />}>
                            <Route path="/my/messages" element={<MyMessages />} />
                        </Route>
                    </Route>
                    <Route element={<AppLayout title="Thông báo" />}>
                        <Route path="/notifications" element={<Notifications />} />
                    </Route>
                    <Route element={<AppLayout title="Gửi thông báo" />}>
                        <Route element={<RequireRole roles={['admin', 'trainer']} />}>
                            <Route path="/announcements" element={<Announcements />} />
                        </Route>
                    </Route>
                    <Route element={<AppLayout title="Lịch PT" />}>
                        <Route element={<RequireRole roles={['admin', 'trainer']} />}>
                            <Route path="/pt-schedule" element={<PtSchedule />} />
                        </Route>
                    </Route>
                    <Route element={<AppLayout title="Bài tập" />}>
                        <Route element={<RequireRole roles={['admin', 'trainer']} />}>
                            <Route path="/exercises" element={<Exercises />} />
                        </Route>
                    </Route>
                    {adminPages.map(({ path, title, element }) => (
                        <Route key={path} element={<AppLayout title={title} />}>
                            <Route element={<RequireRole roles={['admin']} />}>
                                <Route path={path} element={element} />
                            </Route>
                        </Route>
                    ))}
                </Route>

                {/* Thư viện component chỉ có khi phát triển. */}
                {import.meta.env.DEV && (
                    <Route element={<AppLayout title="Thư viện giao diện" />}>
                        <Route path="/ui" element={<UiLibrary />} />
                    </Route>
                )}
                <Route path="*" element={<NotFound />} />
            </Routes>
        </AuthProvider>
    );
}
