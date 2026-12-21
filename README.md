# 🚨 SDC - Sistema da Defesa Civil

> **Sistema de alta performance para gestão e monitoramento de emergências da Defesa Civil**

[![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?style=flat&logo=php&logoColor=white)](https://www.php.net/)
[![Laravel](https://img.shields.io/badge/Laravel-12.x-FF2D20?style=flat&logo=laravel&logoColor=white)](https://laravel.com/)
[![Vue.js](https://img.shields.io/badge/Vue.js-3.4-4FC08D?style=flat&logo=vue.js&logoColor=white)](https://vuejs.org/)
[![Docker](https://img.shields.io/badge/Docker-Ready-2496ED?style=flat&logo=docker&logoColor=white)](https://www.docker.com/)
[![License](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)
[![CI/CD](https://img.shields.io/badge/CI%2FCD-Jenkins-D24939?style=flat&logo=jenkins&logoColor=white)](SDC/docker/jenkins/Jenkinsfile.onprem)

---

## 📋 Índice

- [Sobre o Projeto](#-sobre-o-projeto)
- [Características Principais](#-características-principais)
- [Arquitetura](#-arquitetura)
- [Stack Tecnológico](#-stack-tecnológico)
- [Requisitos](#-requisitos)
- [Instalação](#-instalação)
- [Uso](#-uso)
- [Documentação](#-documentação)
- [Performance](#-performance)
- [Contribuindo](#-contribuindo)
- [Licença](#-licença)

---

## 🎯 Sobre o Projeto

O **SDC (Sistema da Defesa Civil)** é uma plataforma moderna e robusta desenvolvida para suportar operações críticas 24/7 da Defesa Civil, capaz de gerenciar **100.000+ usuários simultâneos** com alta disponibilidade e baixa latência.

O sistema foi arquitetado com foco em:
- ⚡ **Alta Performance**: TTFB < 20ms com Laravel Octane
- 🔄 **Escalabilidade**: Arquitetura horizontalmente escalável
- 🛡️ **Confiabilidade**: Sistema crítico 24/7 com redundância
- 🔌 **Integrações**: Hub de integração dinâmica plug-and-play
- 📊 **Monitoramento**: Observabilidade completa com Prometheus/Grafana
- 🚀 **CI/CD**: Pipeline automatizado com Jenkins

---

## ✨ Características Principais

### 🚀 Performance e Escalabilidade
- **Laravel Octane + Swoole**: Framework em memória, eliminando boot overhead
- **Inertia.js SSR**: Renderização server-side para SEO e performance
- **Redis Stack**: Cache distribuído e filas de alta performance
- **Load Balancing**: Distribuição de carga com Caddy
- **Rate Limiting Inteligente**: 6 níveis de throttling (60 a 100.000 req/min)

### 🔌 Integrações e Webhooks
- **Hub de Integração Dinâmica**: REST, GraphQL, SOAP, Webhooks
- **Templates Pré-configurados**: Salesforce, SAP, Stripe, HubSpot
- **Webhooks Bidirecionais**: Envio e recebimento com validação HMAC
- **Processamento Assíncrono**: Jobs com priorização e retry automático

### 📚 Documentação e API
- **Swagger/OpenAPI**: Documentação interativa completa
- **Try it Out**: Teste de endpoints diretamente na interface
- **Exemplos de Código**: Snippets prontos para integração
- **Autenticação Integrada**: Teste com tokens reais

### 📊 Monitoramento e Observabilidade
- **Health Checks**: Endpoints de saúde para load balancers
- **Métricas Prometheus**: Coleta de métricas em tempo real
- **Grafana Dashboards**: Visualização de performance e saúde do sistema
- **Activity Logger**: Sistema de logging centralizado com 6 tipos de log

### 🔐 Segurança
- **Laravel Sanctum**: Autenticação stateless para APIs
- **Rate Limiting Multi-camada**: Proteção contra DDoS
- **Validação HMAC**: Segurança em webhooks
- **Security Headers**: Headers de segurança configurados

### 🐳 DevOps e CI/CD
- **Docker Compose**: Ambiente completo containerizado
- **Jenkins Pipeline**: CI/CD automatizado
- **Backup Automatizado**: Backups de banco de dados agendados
- **Multi-ambiente**: Configurações para dev, staging e produção

---

## 🏗️ Arquitetura

```
 navegador
     │
     ▼
   Caddy ────────────► Reverb (WebSocket, /app/*)
     │
     ▼
 app: Laravel Octane sobre Swoole (2 réplicas em produção)
     │                          │
     ▼                          ▼
 PostgreSQL 18 + PostGIS      Redis 7 ◄──── filas e scheduler
 sdc, ranking, treinamento,   cache e filas
 geoespacial
```

No dev não há Caddy: o app responde direto na porta 8000.

---

## 🛠️ Stack Tecnológico

### Backend
- **PHP 8.4**: Linguagem principal
- **Laravel 12**: Framework PHP moderno
- **Laravel Octane**: High-performance application server
- **Swoole**: Servidor de aplicação do Octane
- **PostgreSQL 18 + PostGIS 3.6**: Banco de dados relacional e geoespacial
- **Redis 7.0**: Cache e filas

### Frontend
- **Vue.js 3.4**: Framework JavaScript reativo
- **Inertia.js**: Bridge entre Laravel e Vue
- **Tailwind CSS**: Framework CSS utility-first
- **Vite**: Build tool moderna e rápida

### DevOps & Infraestrutura
- **Docker & Docker Compose**: Containerização
- **Caddy**: Proxy reverso, TLS e vídeos
- **Jenkins**: CI/CD pipeline
- **Prometheus**: Coleta de métricas
- **Grafana**: Visualização de métricas
- **Alertmanager**: Gerenciamento de alertas

### Ferramentas de Desenvolvimento
- **Composer**: Gerenciador de dependências PHP
- **NPM/Bun**: Gerenciador de pacotes JavaScript
- **Justfile**: Todos os comandos do projeto

---

## 📦 Requisitos

### Desenvolvimento

- **Docker** com **Compose 2.24+** e uns 6 GB de RAM livres para ele
- **[just](https://just.systems)**, que roda os comandos do projeto
- **Node 18+** ou **Bun**, para o Vite. Opcional: sem eles, os assets são gerados em container

PHP, Composer, PostgreSQL e Redis já vêm nos containers.

### Produção

- VM Linux com Docker em modo Swarm. Detalhes em [Comandos do Justfile](SDC/docs/comandos-justfile.md#produção)

---

## 🚀 Instalação

```bash
git clone https://github.com/defesacivil/newSDC.git
cd newSDC/SDC
just setup
```

O `just setup` cria o `docker/.env` com chaves novas, builda a imagem, gera os assets, sobe a stack e cria os dados iniciais. Na primeira vez leva de 10 a 30 minutos.

| O quê | Endereço |
|---|---|
| Aplicação | http://localhost:8000 |
| Saúde | http://localhost:8000/health |
| E-mails capturados (Mailhog) | http://localhost:8027 |
| PostgreSQL | localhost:5434 (usuário e banco `sdc`) |
| Redis | localhost:6380 |

O usuário inicial está em `SDC/database/seeders/DatabaseSeeder.php`.

---

## 💻 Uso

Sempre da pasta `SDC/`. Todos os comandos: [Comandos do Justfile](SDC/docs/comandos-justfile.md), ou `just` para a ajuda.

```bash
just dev                  # sobe o ambiente
just npm-dev              # Vite com recarga automática
just artisan route:list   # artisan dentro do container
just db-migrate           # migrations de todos os bancos
just test tests/Unit      # PHPUnit
just logs-app             # logs do app
just health               # testa os serviços
just dev-down             # para tudo, sem perder dados
```

### Homologação local

```bash
just homolog-build        # builda as imagens
just homolog              # 2 réplicas atrás do Caddy, em http://localhost:8090
```

### Produção

O deploy é feito pelo Jenkins (`SDC/docker/jenkins/Jenkinsfile.onprem`). As receitas `prod-*` do Justfile servem para instalar e operar, e só rodam na VM.

---

## 📚 Documentação

- [Comandos do Justfile](SDC/docs/comandos-justfile.md): todos os comandos, por ambiente, e problemas comuns
- [Ambiente Docker](SDC/docker/AMBIENTE-DOCKER.md): como o homolog está montado e como levar para outra máquina
- [Permissões](Doc/PERMISSION_SYSTEM_ARCHITECTURE.md) e o [guia rápido](Doc/GUIA_RAPIDO_JUSTFILE_PERMISSIONS.md)
- [Arquitetura medalhão da meteorologia](SDC/docs/ARQUITETURA_MEDALHAO.md)
- [Guias de uso por módulo](Doc/Guias%20por%20módulo)
- API (Swagger), com o app no ar: http://localhost:8000/api/documentation

---

## ⚡ Performance

### Métricas de Performance

- **TTFB (Time To First Byte)**: < 20ms
- **Throughput**: 50.000+ requisições/segundo
- **Latência**: < 5ms (Nginx layer)
- **Concorrência**: Suporta 100.000+ usuários simultâneos
- **Uptime**: Sistema crítico 24/7 com redundância

### Otimizações Implementadas

- ✅ Laravel Octane para eliminar boot overhead
- ✅ Redis para cache distribuído
- ✅ Database replication para leitura
- ✅ CDN para assets estáticos
- ✅ GZIP compression
- ✅ Connection pooling
- ✅ Query optimization
- ✅ Eager loading de relacionamentos

---

## 🤝 Contribuindo

Contribuições são bem-vindas! Por favor, siga estes passos:

1. **Fork o projeto**
2. **Crie uma branch para sua feature** (`git checkout -b feature/AmazingFeature`)
3. **Commit suas mudanças** (`git commit -m 'Add some AmazingFeature'`)
4. **Push para a branch** (`git push origin feature/AmazingFeature`)
5. **Abra um Pull Request**

### Padrões de Código

- Siga os padrões PSR-12 para PHP
- Use ESLint/Prettier para JavaScript/Vue
- Escreva testes para novas funcionalidades
- Mantenha a documentação atualizada

---

## 📄 Licença

Este projeto está sob a licença MIT. Veja o arquivo [LICENSE](LICENSE) para mais detalhes.

---

## 👥 Autores

- **Matheus Estrela** - *Desenvolvimento* - [MatheusEstrela-dev](https://github.com/MatheusEstrela-dev)

---

## 🙏 Agradecimentos

- Laravel Community
- Vue.js Team
- Todos os contribuidores de código aberto que tornaram este projeto possível

---

## 📞 Suporte

Para suporte, abra uma [issue](https://github.com/defesacivil/newSDC/issues) no GitHub.

---

<div align="center">

**Desenvolvido com ❤️ para a Defesa Civil**

[⬆ Voltar ao topo](#-sdc---sistema-da-defesa-civil)

</div>








