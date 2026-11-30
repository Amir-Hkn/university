import Link from "next/link";

const AccessDenied = () => {
    return (
        <main className="container mx-auto px-4 py-8">
            <h1 className="text-2xl font-bold">
                Access Denied
            </h1>

            <p className="my-4">
                You do not have permission to access
                this resource.
            </p>
            <Link href="/">
                Return to homepage
            </Link>
        </main>
    );
};

export default AccessDenied;