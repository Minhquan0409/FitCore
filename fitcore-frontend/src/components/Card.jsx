export default function Card({ title, actions, children }) {
    return (
        <section className="card mb-4">
            {title && (
                <div className="card-header d-flex justify-content-between align-items-center gap-2 py-3">
                    <h2 className="h6 mb-0">{title}</h2>
                    {actions}
                </div>
            )}
            <div className="card-body">{children}</div>
        </section>
    );
}
