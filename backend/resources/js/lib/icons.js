/*
 * The marks of the product, by the name a page asks for.
 *
 * They come out of one set, Lucide (ISC; its notice goes with the build), each imported by name so that only these reach the
 * browser. A name here says what the mark means and not what it shows, so another drawing can take its place for all pages
 * at once. Four stay our own, because no set has them: the coming together of several sets of books, the plug of Odoo, and the
 * two centers whose subject is not a thing.
 */
import {
    ArchiveX, ArrowDown, ArrowDownRight, ArrowLeftRight, ArrowUp, ArrowUpRight, BadgeCheck, BadgePercent, Ban, Banknote, Bell,
    BookOpen, Bookmark, BookmarkCheck, Boxes, Building, BuildingComplex, Calculator, CalendarDays, ChartColumn,
    ChartColumnDecreasing, ChartLine, Check, ChevronDown, ChevronRight, ChevronUp, Circle, CircleArrowDown, CircleDashed,
    CircleMinus, CirclePause, CirclePlay, CircleQuestionMark, CircleUserRound, ClipboardCheck, Compass, Copy, Cpu, Download,
    Ellipsis, FileMinus, FileSpreadsheet, FileText, Flag, FolderTree, Gauge, HandCoins, Hourglass, IdCard, Inbox, Info, KeyRound,
    Landmark, Languages, Layers, LayoutDashboard, LayoutGrid, Link, Lock, LogOut, Magnet, Maximize, Medal, Menu,
    MessageCircleMore, Mic, Minimize, Minus, Monitor, Moon, OctagonExclamationPoint, Package, PackageCheck, PackagePlus, PanelsTopLeft, Paperclip, Percent,
    Plus, Power, Receipt, ReceiptText, Redo2, RefreshCw, Repeat, RotateCw, Route, Scale, Search, ShieldCheck, ShoppingBag,
    ShoppingCart, Sigma, SlidersHorizontal, Split, Square, Sun, SunMoon, Tag, Target, Telescope, Trash, TrendingUp,
    TriangleExclamationPoint, Truck, Undo2, User, UserRound, UserRoundCog, Users, Volume2, Wallet, WifiOff, X,
} from '@lucide/vue';

export const ICONS = {
    // Places
    dashboard: LayoutDashboard,
    sales: TrendingUp,
    finance: Landmark,
    inventory: Package,
    orders: ShoppingBag,
    customers: CircleUserRound,
    purchases: ShoppingCart,
    suppliers: Truck,
    invoices: FileText,
    payments: HandCoins,
    deliveries: PackageCheck,
    products: Tag,
    stock: Boxes,
    targets: Target,
    reports: FileSpreadsheet,
    exports: Download,
    notifications: Bell,
    definitions: CircleQuestionMark,
    users: User,
    person: UserRound,
    roles: UserRoundCog,
    companies: BuildingComplex,
    sync: RefreshCw,
    brands: Bookmark,
    statistics: ChartColumn,
    explorer: ChartLine,
    outlook: Telescope,
    thresholds: Gauge,
    ai: Cpu,
    insights: Flag,
    assistant: MessageCircleMore,
    audit: ClipboardCheck,
    tax: BadgePercent,
    legal: Scale,
    strategy: Compass,
    subscriptions: Repeat,
    scenario: Split,
    abc: ChartColumnDecreasing,
    reorder: PackagePlus,
    budget: Calculator,
    quality: BadgeCheck,
    reconcile: ArrowLeftRight,
    benchmark: Medal,
    classify: FolderTree,
    decisions: BookmarkCheck,
    permissions: ShieldCheck,
    recover: KeyRound,
    display: Monitor,
    map: LayoutGrid,
    calendar: CalendarDays,

    // Figures
    percent: Percent,
    profit: Wallet,
    collections: CircleArrowDown,
    receivables: ArrowUpRight,
    payables: ArrowDownRight,
    cash: Banknote,
    pending: Hourglass,
    average: ReceiptText,
    total: Sigma,
    refund: FileMinus,
    ledger: BookOpen,
    expenses: Receipt,
    estimate: CircleDashed,

    // States
    running: CirclePlay,
    pause: CirclePause,
    blocked: Ban,
    power: Power,
    free: Circle,
    unknown: CircleMinus,
    alert: TriangleExclamationPoint,
    grave: OctagonExclamationPoint,
    setAside: ArchiveX,
    locked: Lock,
    nothing: Inbox,
    info: Info,
    offline: WifiOff,
    meeting: Users,

    // Acts
    link: Link,
    attach: Paperclip,
    microphone: Mic,
    stop: Square,
    speaker: Volume2,
    close: X,
    menu: Menu,
    more: Ellipsis,
    search: Search,
    sliders: SlidersHorizontal,
    plus: Plus,
    minus: Minus,
    check: Check,
    chevron: ChevronRight,
    down: ChevronDown,
    up: ChevronUp,
    sortUp: ArrowUp,
    sortDown: ArrowDown,
    language: Languages,
    light: Sun,
    dark: Moon,
    system: SunMoon,
    leave: LogOut,

    // The tools an office is looked at and arranged with
    house: Building,
    floors: Layers,
    plan: PanelsTopLeft,
    expand: Maximize,
    shrink: Minimize,
    round: Route,
    nameTag: IdCard,
    undo: Undo2,
    redo: Redo2,
    turn: RotateCw,
    duplicate: Copy,
    bin: Trash,
    magnet: Magnet,
};

/** Our own, on the same grid of 24 and in the same line. */
export const OWN = {
    // Three sets of books coming together over one line.
    consolidation: ['M4 3.5h4v5H4z', 'M10 3.5h4v5h-4z', 'M16 3.5h4v5h-4z', 'M6 8.5v3.5h12V8.5', 'M12 8.5V16', 'M5 20.5h14', 'M9 13.5l3 3 3-3'],
    odoo: ['M9 3v6', 'M15 3v6', 'M6 9h12v3a6 6 0 0 1-12 0z', 'M12 18v3'],
    // Somebody at a desk.
    workforce: ['M12 9.6a2.9 2.9 0 1 0 0-5.8 2.9 2.9 0 0 0 0 5.8z', 'M6.6 16.2a5.4 5.4 0 0 1 10.8 0', 'M3.4 16.2h17.2', 'M5.8 16.2v4', 'M18.2 16.2v4'],
    // One place that several systems are read into.
    enterprise: ['M12 14.8a2.8 2.8 0 1 0 0-5.6 2.8 2.8 0 0 0 0 5.6z', 'M9.9 10.1 6.4 6.6', 'M14.1 10.1l3.5-3.5', 'M12 14.8v3.4', 'M5.2 7.2a1.8 1.8 0 1 0 0-3.6 1.8 1.8 0 0 0 0 3.6z', 'M18.8 7.2a1.8 1.8 0 1 0 0-3.6 1.8 1.8 0 0 0 0 3.6z', 'M12 21.8a1.8 1.8 0 1 0 0-3.6 1.8 1.8 0 0 0 0 3.6z'],
};

export const isMark = (name) => Object.hasOwn(ICONS, name) || Object.hasOwn(OWN, name);
