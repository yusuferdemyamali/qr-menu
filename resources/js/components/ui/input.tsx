import * as React from "react"

import { cn } from "@/lib/utils"

function Input({ className, type, ...props }: React.ComponentProps<"input">) {
  return (
    <input
      type={type}
      data-slot="input"
      className={cn(
        "border-input file:text-foreground placeholder:text-muted-foreground selection:bg-primary selection:text-primary-foreground flex min-h-[44px] w-full min-w-0 rounded-[12px] border bg-card px-3.5 py-2.5 text-[15px] shadow-[0_2px_8px_rgb(24_37_28/0.04)] transition-all duration-150 ease-[cubic-bezier(0.2,0.8,0.2,1)] outline-none file:inline-flex file:h-7 file:border-0 file:bg-transparent file:text-sm file:font-medium disabled:pointer-events-none disabled:cursor-not-allowed disabled:opacity-50 md:text-sm",
        "hover:border-ring/60 focus-visible:border-ring focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring",
        "aria-invalid:border-destructive aria-invalid:outline-destructive/30",
        className
      )}
      {...props}
    />
  );
}

export { Input }
