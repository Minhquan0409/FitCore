import { useEffect, useState } from 'react';
import { Col, Container, Nav, Navbar, Row } from 'react-bootstrap';
import { Link } from 'react-router';
import Brand from '../components/Brand';
import { EmptyState, ErrorState, LoadingState } from '../components/States';
import useFetch from '../hooks/useFetch';
import useSiteTheme from '../hooks/useSiteTheme';
import { formatMoney, formatPlanContents, formatSessionTime } from '../lib/format';

const SECTIONS = [
    { id: 'gioi-thieu', label: 'Giới thiệu' },
    { id: 'dich-vu', label: 'Dịch vụ' },
    { id: 'lich-lop', label: 'Lịch lớp' },
    { id: 'huan-luyen-vien', label: 'Huấn luyện viên' },
    { id: 'goi-tap', label: 'Gói tập' },
];

// Chỉ giới thiệu những chức năng hội viên đang dùng được trong hệ thống.
const FEATURES = [
    { icon: 'person-check', title: 'Huấn luyện viên đồng hành', text: 'Được phân công huấn luyện viên theo dõi sát quá trình tập của bạn.' },
    { icon: 'clipboard2-pulse', title: 'Kế hoạch tập riêng', text: 'Xem bài tập, số hiệp, số lần và đánh dấu bài đã hoàn thành.' },
    { icon: 'egg-fried', title: 'Thực đơn dinh dưỡng', text: 'Bữa ăn và lượng calo mỗi ngày do huấn luyện viên lên cho bạn.' },
    { icon: 'calendar-week', title: 'Đặt chỗ lớp học', text: 'Xem lịch, giữ chỗ và hủy chỗ ngay trên điện thoại.' },
    { icon: 'graph-up-arrow', title: 'Theo dõi tiến độ', text: 'Cân nặng, số đo và biểu đồ thay đổi theo thời gian.' },
    { icon: 'card-checklist', title: 'Quản lý gói tập', text: 'Biết gói còn bao nhiêu ngày, gia hạn và xem lại lịch sử thanh toán.' },
];

const STATS = [
    { key: 'trainers', label: 'Huấn luyện viên' },
    { key: 'gym_classes', label: 'Bộ môn' },
    { key: 'plans', label: 'Gói tập đang bán' },
];

const initials = (name) => name.trim().split(/\s+/).slice(-2).map((word) => word[0]).join('').toUpperCase();

/** Trang chủ công khai; gói tập, bộ môn, huấn luyện viên và lịch lớp lấy từ database qua /api/home. */
export default function Home() {
    const home = useFetch('/api/home');
    const data = home.data;

    useSiteTheme();

    useEffect(() => {
        document.title = 'FitCore · Train smarter. Live stronger.';
    }, []);

    // Mỗi khối dữ liệu có đủ trạng thái đang tải, lỗi và trống.
    const fill = (key, emptyMessage, render) => {
        if (home.error) {
            return <ErrorState message={home.error} onRetry={home.reload} />;
        }

        if (!data) {
            return <LoadingState />;
        }

        return data[key].length === 0 ? <EmptyState message={emptyMessage} /> : render(data[key]);
    };

    return (
        <div className="fc-site">
            <Header />

            <main>
                <section className="fc-hero">
                    <Container>
                        <h1 className="fc-display fc-hero-title">Train smarter.<br />Live stronger.</h1>
                        <p className="lead fc-hero-text">
                            FitCore giúp bạn tập đúng cách và theo được lâu dài: có kế hoạch rõ ràng, có người hướng dẫn và nhìn thấy tiến bộ của mình.
                        </p>
                        <div className="d-flex flex-wrap gap-3">
                            <Link to="/register" className="btn btn-primary btn-lg fc-btn">Đăng ký hội viên</Link>
                            <a href="#goi-tap" className="btn btn-outline-light btn-lg fc-btn">Xem gói tập</a>
                        </div>
                        {data && (
                            <dl className="fc-hero-stats">
                                {STATS.map((stat) => (
                                    <div key={stat.key}>
                                        <dd className="fc-display mb-0">{data.stats[stat.key]}</dd>
                                        <dt>{stat.label}</dt>
                                    </div>
                                ))}
                            </dl>
                        )}
                    </Container>
                </section>

                <section id="gioi-thieu" className="fc-section">
                    <Container>
                        <Row className="gy-5 gx-lg-5 align-items-center">
                            <Col lg={6}>
                                <h2 className="fc-display">Nâng tầm hành trình tập luyện</h2>
                                <p className="text-secondary">
                                    Dù mới bắt đầu hay đã tập nhiều năm, bạn đều có một nơi ghi lại buổi tập, thực đơn và số đo để biết mình đang đi đến đâu.
                                </p>
                                <div className="fc-panel p-4 mt-4">
                                    <h3 className="h6 text-uppercase fw-bold">Mọi thứ trong một tài khoản</h3>
                                    <p className="text-secondary">Gói tập, lịch lớp, điểm danh và thanh toán đều xem được bất cứ lúc nào.</p>
                                    <h3 className="h6 text-uppercase fw-bold">Có người theo sát</h3>
                                    <p className="text-secondary mb-0">Huấn luyện viên được phân công cập nhật kế hoạch theo tiến độ thực tế của bạn.</p>
                                </div>
                            </Col>
                            <Col lg={6}>
                                <img src="/images/about.jpg" alt="Giá tạ đơn trong phòng tập" className="img-fluid fc-photo" loading="lazy" />
                            </Col>
                        </Row>
                    </Container>
                </section>

                <section id="dich-vu" className="fc-section pt-0">
                    <Container>
                        <h2 className="visually-hidden">Dịch vụ</h2>
                        <Row className="g-4">
                            {FEATURES.map((feature) => (
                                <Col sm={6} lg={4} key={feature.title}>
                                    <i className={`bi bi-${feature.icon} fc-feature-icon`} aria-hidden="true" />
                                    <h3 className="h6 text-uppercase fw-bold mt-3">{feature.title}</h3>
                                    <p className="text-secondary mb-0">{feature.text}</p>
                                </Col>
                            ))}
                        </Row>
                    </Container>
                </section>

                <section id="lich-lop" className="fc-section fc-section-alt">
                    <Container>
                        <SectionHeading title="Lịch lớp sắp tới" note="Đăng nhập bằng tài khoản hội viên để giữ chỗ. Cần có gói đúng bộ môn còn hiệu lực." />
                        {fill('sessions', 'Chưa có buổi học nào sắp tới.', (sessions) => sessions.map((session) => <SessionRow key={session.id} session={session} />))}
                    </Container>
                </section>

                <section className="fc-band">
                    <Container className="text-center">
                        <h2 className="fc-display">Chọn bộ môn của bạn</h2>
                        {data && data.gym_classes.length > 0 && (
                            <ul className="list-inline mb-4">
                                {data.gym_classes.map((item) => (
                                    <li key={item.id} className="list-inline-item fc-chip mb-2" title={item.description ?? undefined}>{item.name}</li>
                                ))}
                            </ul>
                        )}
                        <Link to="/register" className="btn btn-primary btn-lg fc-btn">Tham gia ngay</Link>
                    </Container>
                </section>

                <section id="huan-luyen-vien" className="fc-section">
                    <Container>
                        <SectionHeading title="Đội ngũ huấn luyện viên" note="Những người sẽ cùng bạn tập đúng kỹ thuật và giữ nhịp đều đặn." />
                        {fill('trainers', 'Chưa có huấn luyện viên nào.', (trainers) => (
                            <Row className="g-3 justify-content-center">
                                {trainers.map((trainer) => (
                                    <Col sm={6} lg={3} key={trainer.id}>
                                        <article className="fc-trainer h-100">
                                            <div className="fc-trainer-avatar" aria-hidden="true">{initials(trainer.name)}</div>
                                            <div className="fc-trainer-info">
                                                <h3 className="h5 text-uppercase fw-bold mb-1">{trainer.name}</h3>
                                                <p className="small text-uppercase text-secondary mb-0">
                                                    {[trainer.specialization, trainer.experience_years ? `${trainer.experience_years} năm kinh nghiệm` : null].filter(Boolean).join(' · ')}
                                                </p>
                                                {trainer.bio && <p className="small mt-2 mb-0 fc-pre-line">{trainer.bio}</p>}
                                            </div>
                                        </article>
                                    </Col>
                                ))}
                            </Row>
                        ))}
                    </Container>
                </section>

                <section id="goi-tap" className="fc-section fc-section-alt">
                    <Container>
                        <SectionHeading title="Gói tập" note="Chọn gói phù hợp, tạo tài khoản rồi thanh toán trực tiếp trên hệ thống hoặc tại quầy." />
                        {fill('plans', 'Hiện chưa có gói tập nào đang bán.', (plans) => <Plans plans={plans} />)}
                    </Container>
                </section>
            </main>

            <Footer />
        </div>
    );
}

function Header() {
    const [open, setOpen] = useState(false);

    return (
        <Navbar expand="lg" expanded={open} onToggle={setOpen} className="fc-site-header sticky-top">
            <Container>
                <Link to="/" className="navbar-brand fs-4"><Brand /></Link>
                <Navbar.Toggle aria-controls="fc-home-menu" label="Đóng hoặc mở menu" />
                <Navbar.Collapse id="fc-home-menu">
                    <Nav as="nav" className="fc-site-nav mx-auto" aria-label="Menu trang chủ">
                        {SECTIONS.map((section) => (
                            <a key={section.id} className="nav-link" href={`#${section.id}`} onClick={() => setOpen(false)}>{section.label}</a>
                        ))}
                    </Nav>
                    <div className="d-flex gap-2 py-2 py-lg-0">
                        <Link to="/login" className="btn btn-outline-light">Đăng nhập</Link>
                        <Link to="/register" className="btn btn-primary">Đăng ký</Link>
                    </div>
                </Navbar.Collapse>
            </Container>
        </Navbar>
    );
}

function SectionHeading({ title, note }) {
    return (
        <div className="text-center mb-5">
            <h2 className="fc-display">{title}</h2>
            <p className="text-secondary mx-auto fc-section-note">{note}</p>
        </div>
    );
}

function SessionRow({ session }) {
    const when = formatSessionTime(session.starts_at, session.ends_at);

    return (
        <article className="fc-event">
            <div>
                <h3 className="h4 text-uppercase fw-bold">{session.gym_class}</h3>
                <p className="mb-1"><i className="bi bi-calendar-event fc-accent me-2" aria-hidden="true" />{when}</p>
                <p className="mb-0 text-secondary"><i className="bi bi-person fc-accent me-2" aria-hidden="true" />{session.trainer}</p>
            </div>
            <div>
                <p className="small text-uppercase text-secondary mb-1">Địa điểm</p>
                <p className="mb-0">{session.room ?? 'Thông báo tại quầy'}</p>
            </div>
            <div className="text-md-end">
                <p className="small mb-2">{session.seats_left > 0 ? `Còn ${session.seats_left} chỗ` : 'Đã đủ chỗ'}</p>
                {session.seats_left > 0 && (
                    <Link to="/login" state={{ from: '/my/classes' }} className="btn btn-primary fc-btn" aria-label={`Đặt chỗ ${session.gym_class} ${when}`}>Đặt chỗ</Link>
                )}
            </div>
        </article>
    );
}

function Plans({ plans }) {
    // Máy chủ đã sắp theo loại; ghi loại ngay trên thẻ để lưới không bị hở khi một loại chỉ có một gói.
    return (
        <Row className="g-4">
            {plans.map((plan) => (
                <Col md={6} lg={4} xl={3} key={plan.id}>
                    <div className="fc-plan h-100">
                        <p className="small text-uppercase fw-semibold fc-accent mb-2">{plan.category.label}</p>
                        <h3 className="h6 text-uppercase fw-bold">{plan.name}</h3>
                        <p className="fc-price mb-1">{formatMoney(plan.price)}</p>
                        <p className="text-secondary">{formatPlanContents(plan)}</p>
                        {plan.benefits && <p className="small fc-pre-line">{plan.benefits}</p>}
                        {/* Đăng ký xong được chuyển thẳng tới trang thanh toán của gói đã chọn. */}
                        <Link to="/register" state={{ from: `/my/checkout?plan=${plan.id}` }} className="btn btn-primary fc-btn mt-auto" aria-label={`Chọn ${plan.name}`}>Chọn gói</Link>
                    </div>
                </Col>
            ))}
        </Row>
    );
}

function Footer() {
    return (
        <footer className="fc-site-footer py-5">
            <Container>
                <Row className="g-4">
                    <Col md={6}>
                        <p className="fs-3 mb-2"><Brand /></p>
                        <p className="lead mb-0">Tập thông minh hơn,<br />sống khỏe mạnh hơn.</p>
                    </Col>
                    <Col xs={6} md={3}>
                        <h2 className="small text-uppercase text-secondary">Khám phá</h2>
                        <ul className="list-unstyled mb-0">
                            {SECTIONS.map((section) => <li key={section.id}><a href={`#${section.id}`} className="link-light text-decoration-none">{section.label}</a></li>)}
                        </ul>
                    </Col>
                    <Col xs={6} md={3}>
                        <h2 className="small text-uppercase text-secondary">Hội viên</h2>
                        <ul className="list-unstyled mb-0">
                            <li><Link to="/login" className="link-light text-decoration-none">Đăng nhập tài khoản</Link></li>
                            <li><Link to="/register" className="link-light text-decoration-none">Tạo tài khoản mới</Link></li>
                            <li><Link to="/forgot-password" className="link-light text-decoration-none">Quên mật khẩu</Link></li>
                        </ul>
                    </Col>
                </Row>
            </Container>
        </footer>
    );
}
