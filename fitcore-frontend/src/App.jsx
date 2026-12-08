import { Route, Routes } from 'react-router';
import { AuthProvider } from './auth/AuthContext';
import { GuestOnly, RequireAuth, RequireRole } from './auth/RouteGuards';
import AppLayout from './layouts/AppLayout';
import Accounts from './pages/admin/Accounts';
import Attendances from './pages/admin/Attendances';
import MemberDetail from './pages/admin/MemberDetail';
import Members from './pages/admin/Members';
import Payments from './pages/admin/Payments';
import Plans from './pages/admin/Plans';
import TrainerDetail from './pages/admin/TrainerDetail';
import Trainers from './pages/admin/Trainers';
import ForgotPassword from './pages/auth/ForgotPassword';
import Login from './pages/auth/Login';
import Register from './pages/auth/Register';
import ResetPassword from './pages/auth/ResetPassword';
import Dashboard from './pages/Dashboard';
import TrainerMemberSessions from './pages/trainer/TrainerMemberSessions';
import TrainerMembers from './pages/trainer/TrainerMembers';
import Checkout from './pages/member/Checkout';
import MyAttendance from './pages/member/MyAttendance';
import MyMembership from './pages/member/MyMembership';
import NotFound from './pages/NotFound';
import Profile from './pages/Profile';
import UiLibrary from './pages/UiLibrary';

const adminPages = [
    { path: '/admin/members', title: 'Hội viên', element: <Members /> },
    { path: '/admin/members/:id', title: 'Chi tiết hội viên', element: <MemberDetail /> },
    { path: '/admin/trainers', title: 'Huấn luyện viên', element: <Trainers /> },
    { path: '/admin/trainers/:id', title: 'Chi tiết huấn luyện viên', element: <TrainerDetail /> },
    { path: '/admin/plans', title: 'Gói tập', element: <Plans /> },
    { path: '/admin/payments', title: 'Thanh toán', element: <Payments /> },
    { path: '/admin/attendances', title: 'Điểm danh', element: <Attendances /> },
    { path: '/admin/accounts', title: 'Tài khoản', element: <Accounts /> },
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

                <Route element={<RequireAuth />}>
                    <Route element={<AppLayout title="Tổng quan" />}>
                        <Route path="/" element={<Dashboard />} />
                    </Route>
                    <Route element={<AppLayout title="Hồ sơ cá nhân" />}>
                        <Route path="/profile" element={<Profile />} />
                    </Route>
                    <Route element={<AppLayout title="Gói tập của tôi" />}>
                        <Route element={<RequireRole roles={['member']} />}>
                            <Route path="/my/membership" element={<MyMembership />} />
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
                    <Route element={<AppLayout title="Hội viên của tôi" />}>
                        <Route element={<RequireRole roles={['trainer']} />}>
                            <Route path="/trainer/members" element={<TrainerMembers />} />
                            <Route path="/trainer/members/:id" element={<TrainerMemberSessions />} />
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
