import { useQuery } from '@tanstack/react-query'
import {
  CheckCircle2,
  XCircle,
  MonitorSmartphone,
  Server,
  Database,
  RefreshCw,
} from 'lucide-react'

import { fetchHealth } from './api/health'

function App() {
  const {
    data: health,
    isFetching,
    isError,
    refetch,
  } = useQuery({
    queryKey: ['system', 'health'],
    queryFn: fetchHealth,
    retry: false,
    staleTime: 0,
  })

  const services = [
    {
      label: 'Interface React',
      icon: MonitorSmartphone,
      available: true,
    },
    {
      label: 'API Symfony',
      icon: Server,
      available: !isError && (health?.services.api ?? false),
    },
    {
      label: 'Base de données MariaDB',
      icon: Database,
      available: !isError && (health?.services.database ?? false),
    },
  ]

  return (
    <main className="flex min-h-screen items-center justify-center bg-sce-background p-6">
      <section className="w-full max-w-lg rounded-2xl border border-sce-border bg-white p-8 shadow-sm">

        <header className="mb-8 text-center">
          <MonitorSmartphone
            size={48}
            strokeWidth={1.5}
            className="mx-auto mb-5 text-sce-blue"
          />

          <h1 className="text-3xl font-bold text-sce-navy">
            SCE DIGITAL
          </h1>

          <p className="mt-2 text-lg text-sce-blue">
            Request Management System
          </p>

          <p className="mt-4 text-sm text-slate-500">
            SMART CONSULTING ENGINEERING
          </p>
        </header>

        <h2 className="mb-4 font-semibold text-sce-navy">
          Diagnostic de l'application
        </h2>

        <div className="space-y-3" aria-live="polite">
          {services.map((service, index) => (
            <div
              key={service.label}
              className="flex items-center gap-3 rounded-lg bg-slate-50 p-4"
            >
              <service.icon
                size={21}
                className="shrink-0 text-sce-blue"
              />

              <span className="flex-1 text-sm font-medium">
                {service.label}
              </span>

              {isFetching && index !== 0 ? (
                <RefreshCw
                  size={18}
                  className="animate-spin text-slate-400"
                  aria-label="Vérification en cours"
                />
              ) : service.available ? (
                <CheckCircle2
                  size={21}
                  className="text-sce-turquoise"
                  aria-label="Opérationnel"
                />
              ) : (
                <XCircle
                  size={21}
                  className="text-red-500"
                  aria-label="Indisponible"
                />
              )}
            </div>
          ))}
        </div>

        {isError && (
          <p role="alert" className="mt-4 text-sm text-red-600">
            Impossible de communiquer avec le serveur.
          </p>
        )}

        {!isError && health?.status === 'degraded' && (
          <p role="alert" className="mt-4 text-sm text-red-600">
            La base de données est actuellement indisponible.
          </p>
        )}

        <button
          type="button"
          onClick={() => void refetch()}
          disabled={isFetching}
          className="mt-6 flex w-full items-center justify-center gap-2 rounded-lg bg-sce-navy px-4 py-3 text-sm font-medium text-white transition-colors hover:bg-sce-blue disabled:opacity-50"
        >
          <RefreshCw
            size={17}
            className={isFetching ? 'animate-spin' : ''}
          />

          {isFetching
            ? 'Vérification...'
            : 'Vérifier la connexion'}
        </button>

        <footer className="mt-8 border-t border-sce-border pt-4 text-center text-xs text-slate-500">
          Application interne · Environnement de développement
        </footer>

      </section>
    </main>
  )
}

export default App
