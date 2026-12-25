function App() {
  return (
      <div className="min-h-screen bg-slate-950 text-white">

        <nav className="border-b border-slate-800 px-8 py-5">
          <div className="mx-auto max-w-7xl">
            <h1 className="text-2xl font-bold text-blue-400">
              PayFlow
            </h1>

            <p className="text-sm text-slate-400">
              Purchase, Payment & Subscription Platform
            </p>
          </div>
        </nav>

        <main className="mx-auto max-w-7xl px-8 py-20">

          <div className="max-w-2xl">

                    <span className="rounded-full bg-blue-500/10 px-4 py-2 text-sm text-blue-400">
                        Payment Infrastructure
                    </span>

            <h2 className="mt-8 text-5xl font-bold leading-tight">
              Payments made
              <span className="text-blue-400">
                            {" "}simple.
                        </span>
            </h2>

            <p className="mt-6 text-lg text-slate-400">
              Manage purchases, subscriptions, invoices
              and payments from one platform.
            </p>

            <div className="mt-10 flex flex-wrap gap-4">

              <button className="rounded-lg bg-blue-600 px-6 py-3 font-semibold hover:bg-blue-700">
                Explore Platform
              </button>

              <button className="rounded-lg border border-slate-700 px-6 py-3 font-semibold hover:bg-slate-800">
                Learn More
              </button>

            </div>

          </div>

        </main>

        <footer className="border-t border-slate-800 px-8 py-6 text-center text-sm text-slate-500">
          PayFlow © 2026. All rights reserved.
        </footer>

      </div>
  )
}

export default App